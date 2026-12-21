<?php

namespace App\Domain\Customers;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Enums\HeroMotion;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\ZoneService;
use App\Domain\Menu\MenuBuilder;
use App\Domain\Menu\Models\Product;
use App\Domain\Menu\Support\MenuCache;
use App\Domain\Orders\Models\Rating;
use App\Domain\Orders\Pricing\DeliveryFee;
use App\Domain\Orders\Support\BranchLoad;
use App\Domain\Orders\Support\PrepTimePredictor;
use App\Domain\Seo\Thumbnails;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Collection;

/**
 * What the customer web app opens on: the food court (every brand that
 * delivers to a point, through its best branch) and one brand's storefront
 * (theme, serving branch and menu in one call).
 *
 * "Best branch" uses the routing weights without a cart: distance, kitchen
 * load and a typical prep time (the brand's average dish), lowest score
 * wins, among branches that take orders now.
 *
 * Hot path (every app open): the menu and each brand's typical prep time
 * come from the cache (keyed on the brand's menu version, so a menu edit
 * rebuilds them), kitchen loads are counted in one grouped query and the
 * branches' upcoming hour exceptions are eager loaded.
 */
final class Storefronts
{
    /** Typical prep minutes for a brand without active dishes. */
    private const DEFAULT_PREP_MINUTES = 10;

    /** @var array<int, int> brand id → average prep minutes of its active dishes */
    private array $typicalPrep = [];

    public function __construct(
        private readonly ZoneService $zones,
        private readonly BranchLoad $load,
        private readonly PrepTimePredictor $prep,
        private readonly DeliveryFee $fees,
        private readonly SettingsService $settings,
        private readonly MenuBuilder $menus,
        private readonly Cache $cache,
        private readonly MenuCache $menuKeys,
    ) {}

    /**
     * C1: brands delivering to the point. Open ones first by ETA, then the
     * closed ones that cover it (soonest opening first).
     *
     * @return array{data: list<array<string, mixed>>, meta: array{covered: bool}}
     */
    public function foodCourt(float $lat, float $lng, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        $covering = $this->zones->branchesCovering($lat, $lng)
            ->filter(fn (array $m) => $m['branch']->brand->is_active);
        $loads = $this->load->counts($covering->map(fn (array $m) => $m['branch']->id)->values()->all());
        $byBrand = $covering->groupBy(fn (array $m) => $m['branch']->brand_id);

        $open = [];
        $closed = [];
        foreach ($byBrand as $matches) {
            $evaluated = $matches->map(fn (array $m) => $this->evaluate($m['branch'], $m['distance_km'], $now, $loads[$m['branch']->id] ?? null));
            $best = $this->best($evaluated);

            if ($best !== null) {
                $open[] = $this->entry($best, true);

                continue;
            }

            $soonest = $evaluated
                ->sortBy(fn (array $e) => [$e['opens_at']?->getTimestamp() ?? PHP_INT_MAX, $e['distance_km'] ?? 0.0])
                ->first();
            if ($soonest !== null) {
                $closed[] = $this->entry($soonest, false);
            }
        }

        usort($open, fn (array $a, array $b) => [$a['eta_min'], $a['branch']['distance_km'], $a['brand']['id']] <=> [$b['eta_min'], $b['branch']['distance_km'], $b['brand']['id']]);
        usort($closed, fn (array $a, array $b) => [$a['opens_at'] ?? "\u{FFFF}", $a['brand']['id']] <=> [$b['opens_at'] ?? "\u{FFFF}", $b['brand']['id']]);

        $entries = [...$open, ...$closed];
        $ratings = $this->brandRatings(array_map(fn (array $e) => (int) $e['brand']['id'], $entries));
        foreach ($entries as $i => $entry) {
            $entries[$i]['rating'] = $ratings[(int) $entry['brand']['id']] ?? null;
        }

        return ['data' => $entries, 'meta' => ['covered' => $byBrand->isNotEmpty()]];
    }

    /**
     * Each brand's food rating over all its branches: the average of the
     * stars customers gave (one decimal) and how many ratings that is.
     * Brands nobody has rated yet are left out (the app shows them as new).
     * Kept for ten minutes, so the food court stays one cached read per
     * brand set; a new rating shows within that time.
     *
     * @param  list<int>  $brandIds
     * @return array<int, array{average: float, count: int}>
     */
    private function brandRatings(array $brandIds): array
    {
        if ($brandIds === []) {
            return [];
        }
        sort($brandIds);

        /** @var array<int, array{average: float, count: int}> */
        return $this->cache->remember(
            'brand-ratings:'.md5(implode(',', $brandIds)),
            now()->addMinutes(10),
            fn () => $this->queryBrandRatings($brandIds),
        );
    }

    /**
     * @param  list<int>  $brandIds
     * @return array<int, array{average: float, count: int}>
     */
    private function queryBrandRatings(array $brandIds): array
    {
        return Rating::query()
            ->join('branches', 'branches.id', '=', 'ratings.branch_id')
            ->whereIn('branches.brand_id', $brandIds)
            ->groupBy('branches.brand_id')
            ->selectRaw('branches.brand_id as brand_id, avg(ratings.food_stars) as average, count(*) as total')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->getAttribute('brand_id') => [
                'average' => round((float) $row->getAttribute('average'), 1),
                'count' => (int) $row->getAttribute('total'),
            ]])
            ->all();
    }

    /**
     * C2: one brand's storefront. With a point it covers and an open branch
     * there, that branch serves (delivery available). Otherwise delivery is
     * unavailable and the branch is the nearest open one for pickup (the
     * first open one without a point), else the nearest/first active one.
     *
     * @return array<string, mixed>|null null when the brand has no active branch
     */
    public function storefront(Brand $brand, ?float $lat, ?float $lng, string $locale, ?CarbonImmutable $now = null, ?int $branchId = null): ?array
    {
        $now ??= CarbonImmutable::now();
        $hasPoint = $lat !== null && $lng !== null;

        $covering = collect();
        $delivering = null;
        if ($hasPoint) {
            $covering = $this->zones->branchesCovering($lat, $lng, $brand->id);
            $loads = $this->load->counts($covering->map(fn (array $m) => $m['branch']->id)->values()->all());
            $covering = $covering->map(fn (array $m) => $this->evaluate($m['branch'], $m['distance_km'], $now, $loads[$m['branch']->id] ?? null));
            $delivering = $this->best($covering);
        }

        // Every active branch, nearest first: the customer may choose one.
        $branches = Branch::query()
            ->with(['hourExceptions' => ZoneService::upcomingExceptions($now)])
            ->where('brand_id', $brand->id)->where('is_active', true)->orderBy('id')->get();
        if ($branches->isEmpty()) {
            return null;
        }
        $loads = $this->load->counts($branches->map(fn (Branch $b) => $b->id)->all());
        $evaluated = $branches->map(fn (Branch $b) => $this->evaluate(
            $b,
            $hasPoint ? round(ZoneService::haversineKm($lat, $lng, $b->lat, $b->lng), 2) : null,
            $now,
            $loads[$b->id] ?? null,
        ));
        $order = fn (Collection $c) => $hasPoint ? $c->sortBy(fn (array $e) => $e['distance_km'])->values() : $c->values();
        $evaluated = $order($evaluated);
        $deliversIds = $covering->map(fn (array $e) => $e['branch']->id)->all();

        // The customer's choice, else the one that delivers, else the nearest open one.
        $picked = 'delivery';
        $chosen = $branchId === null ? null : $evaluated->first(fn (array $e) => $e['branch']->id === $branchId);
        if ($chosen !== null) {
            $picked = 'chosen';
            // It delivers only if it covers the customer's point.
            $delivering = $covering->first(fn (array $e) => $e['branch']->id === $branchId);
        } else {
            $chosen = $delivering;
        }
        if ($chosen === null) {
            $picked = $hasPoint ? 'nearest' : 'first';
            $chosen = $evaluated->filter(fn (array $e) => $e['open'])->first() ?? $evaluated->first();
        }

        /** @var Branch $branch */
        $branch = $chosen['branch'];

        return [
            'brand' => self::brand($brand, $branch),
            'branch' => [
                'id' => $branch->id,
                'name' => $branch->localized('name'),
                'status' => $this->customerStatus($branch, $chosen['open'], $now),
                'phone' => $branch->phone,
                'location' => ['lat' => $branch->lat, 'lng' => $branch->lng],
                'distance_km' => $chosen['distance_km'],
                'opens_at' => $chosen['open'] ? null : $chosen['opens_at']?->toIso8601ZuluString(),
            ],
            'delivery' => [
                'available' => $delivering !== null,
                'eta_min' => $delivering === null ? null : $delivering['eta_min'],
                'delivery_fee' => $delivering === null ? 0 : $delivering['delivery_fee'],
                'min_order' => $this->fees->minimumOrder($branch),
            ],
            'pickup' => [
                'available' => $chosen['open'],
                'prep_min' => $chosen['open'] ? $chosen['prep_min'] : null,
            ],
            'drive_thru' => [
                'available' => $chosen['open'] && $branch->drive_thru,
                'prep_min' => $chosen['open'] && $branch->drive_thru ? $chosen['prep_min'] : null,
                'lanes' => $branch->drive_thru ? $branch->laneNames($locale) : [],
            ],
            'picked' => $picked,
            'branches' => $evaluated->map(fn (array $e): array => [
                'id' => $e['branch']->id,
                'name' => $e['branch']->localized('name'),
                'status' => $this->customerStatus($e['branch'], $e['open'], $now),
                'distance_km' => $e['distance_km'],
                'opens_at' => $e['open'] ? null : $e['opens_at']?->toIso8601ZuluString(),
                'drive_thru' => $e['branch']->drive_thru,
                'delivers' => in_array($e['branch']->id, $deliversIds, true),
            ])->values()->all(),
            'currency' => (string) config('platform.currency'),
            'menu' => $this->menus->forBranch($branch, $locale, $now),
        ];
    }

    /**
     * The brand card shared by the food court and the storefront.
     *
     * @return array{id: int, slug: string, name: string, tagline: string|null, logo_url: string|null, cover_url: string|null, colors: array<string, string>|object, hero_motion: string|null}
     */
    public static function brand(Brand $brand, ?Branch $branch = null): array
    {
        // The serving branch's own look, where it has one, over the brand's.
        $logo = $branch?->logo_path ?: $brand->logo_path;
        $cover = $branch?->cover_path ?: $brand->cover_path;
        $colors = array_merge($brand->colors ?? [], $branch->colors ?? []);
        $tagline = ($branch === null ? '' : $branch->localized('tagline')) ?: $brand->localized('tagline');

        return [
            'id' => $brand->id,
            'slug' => $brand->slug,
            'name' => $brand->localized('name'),
            'tagline' => $tagline ?: null,
            'logo_url' => $logo ? asset('storage/'.$logo) : null,
            // Without a cover the app falls back to the brand's colours.
            'cover_url' => app(Thumbnails::class)->asset($cover, Thumbnails::COVER),
            'colors' => $colors === [] ? (object) [] : $colors,
            // The storefront's motion piece, chosen or guessed; null for none.
            'hero_motion' => HeroMotion::for($brand)?->value,
        ];
    }

    /**
     * @param  array{branch: Branch, distance_km: float|null, open: bool, opens_at: CarbonImmutable|null, score: float, prep_min: int, eta_min: int, delivery_fee: int}  $e
     * @return array<string, mixed>
     */
    private function entry(array $e, bool $open): array
    {
        $branch = $e['branch'];

        return [
            'brand' => self::brand($branch->brand, $branch),
            'branch' => [
                'id' => $branch->id,
                'name' => $branch->localized('name'),
                'status' => $this->customerStatus($branch, $open, CarbonImmutable::now()),
                'distance_km' => $e['distance_km'],
            ],
            'eta_min' => $open ? $e['eta_min'] : null,
            'delivery_fee' => $e['delivery_fee'],
            'min_order' => $this->fees->minimumOrder($branch),
            'currency' => (string) config('platform.currency'),
            'open' => $open,
            'opens_at' => $open ? null : $e['opens_at']?->toIso8601ZuluString(),
        ];
    }

    /**
     * The open branch with the lowest routing score.
     *
     * @param  Collection<int, array{branch: Branch, distance_km: float|null, open: bool, opens_at: CarbonImmutable|null, score: float, prep_min: int, eta_min: int, delivery_fee: int}>  $evaluated
     * @return array{branch: Branch, distance_km: float|null, open: bool, opens_at: CarbonImmutable|null, score: float, prep_min: int, eta_min: int, delivery_fee: int}|null
     */
    private function best(Collection $evaluated): ?array
    {
        return $evaluated->filter(fn (array $e) => $e['open'])->sortBy('score')->first();
    }

    /**
     * Can the branch take an order now, how good a choice it is, and when it
     * opens if it can't.
     *
     * @param  array{load: int, cooking: int}|null  $load  pre-counted (BranchLoad::counts), else counted here
     * @return array{branch: Branch, distance_km: float|null, open: bool, opens_at: CarbonImmutable|null, score: float, prep_min: int, eta_min: int, delivery_fee: int}
     */
    private function evaluate(Branch $branch, ?float $km, CarbonImmutable $now, ?array $load = null): array
    {
        $scope = $branch->settingScope();
        $ratio = $load === null ? $this->load->ratio($branch) : $load['load'] / max(1, $branch->max_parallel_orders);
        $pauseAt = (int) $this->settings->get('order.pause_at_percent', $scope, 150) / 100;
        $open = $branch->acceptsOrdersAt($now) && $ratio < $pauseAt;

        $prep = $this->prep->predict($branch, [['minutes' => $this->typicalPrep($branch->brand_id), 'quantity' => 1]], $load['cooking'] ?? null);
        $travel = $km === null ? 0 : $this->prep->travelMinutes($branch, $km);

        $score = (float) $this->settings->get('routing.weight_distance', $scope, 1.0) * ($km ?? 0)
            + (float) $this->settings->get('routing.weight_load', $scope, 10.0) * $ratio
            + (float) $this->settings->get('routing.weight_prep', $scope, 0.5) * $prep;

        return [
            'branch' => $branch,
            'distance_km' => $km,
            'open' => $open,
            'opens_at' => $open ? null : $this->opensAt($branch, $now),
            'score' => round($score, 3),
            'prep_min' => $prep,
            'eta_min' => $prep + $travel,
            'delivery_fee' => $km === null ? 0 : $this->fees->for($branch, $km, 0),
        ];
    }

    /**
     * The status a customer sees: the branch's own (open, busy, paused,
     * closed), except that one set to open which can't take an order now
     * reads "closed" outside its opening hours and "paused" while its
     * kitchen is too full. Otherwise the apps show "Open now" over a
     * storefront where nothing can be ordered.
     */
    private function customerStatus(Branch $branch, bool $open, CarbonImmutable $now): string
    {
        $status = $branch->effectiveStatus($now);
        if ($open || ! $status->acceptsOrders()) {
            return $status->value;
        }

        return ! $branch->is_active || ! $branch->hours()->isOpenAt($now)
            ? BranchStatus::Closed->value
            : BranchStatus::Paused->value;
    }

    /** When a branch that can't take orders now will again, if known. */
    private function opensAt(Branch $branch, CarbonImmutable $now): ?CarbonImmutable
    {
        if (! $branch->is_active) {
            return null;
        }

        $status = $branch->effectiveStatus($now);
        if (in_array($status, [BranchStatus::Paused, BranchStatus::Closed], true)) {
            $until = $branch->paused_until;
            if ($until === null) {
                return null;
            }

            return $branch->hours()->isOpenAt($until) ? $until : $branch->hours()->nextOpening($until);
        }

        return $branch->hours()->isOpenAt($now) ? null : $branch->hours()->nextOpening($now);
    }

    /**
     * The brand's average active-dish prep time, cached until its menu
     * changes (products bump the menu version, see FlushesMenuCache).
     */
    private function typicalPrep(int $brandId): int
    {
        return $this->typicalPrep[$brandId] ??= (int) $this->cache->remember(
            $this->menuKeys->typicalPrepKey($brandId),
            CarbonImmutable::now()->addDay(),
            function () use ($brandId): int {
                $avg = Product::withoutGlobalScopes()
                    ->where('brand_id', $brandId)
                    ->where('is_active', true)
                    ->avg('prep_minutes');

                return $avg === null ? self::DEFAULT_PREP_MINUTES : (int) round((float) $avg);
            },
        );
    }
}

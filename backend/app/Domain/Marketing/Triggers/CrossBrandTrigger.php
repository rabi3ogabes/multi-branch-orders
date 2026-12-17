<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\ZoneService;
use App\Domain\Customers\Models\Address;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Cross-brand discovery: a customer with `after_orders` delivered orders
 * from one brand (default 3) and none from another brand of the company is
 * introduced to the best one they haven't tried:
 *
 * - candidates: active brands of the company they never ordered from that
 *   deliver to them (their default address, else latest address, else their
 *   latest delivery point; without any location, every such brand);
 * - best: most delivered orders company-wide in the last 30 days, then the
 *   nearest serving branch.
 *
 * Only customers active in the last 60 days are looked at. The campaign and
 * its voucher are the suggested brand's (its override, else the company
 * default); dedupe per suggested brand ("cross:{brand}").
 * Vars: name, brand, from_brand (+ coupon vars). Link /b/{slug}.
 */
final class CrossBrandTrigger implements Trigger
{
    public const ACTIVE_DAYS = 60;

    public const POPULAR_DAYS = 30;

    /** @var array<int, array<int, int>> company → brand → recent deliveries */
    private array $popularity = [];

    public function __construct(
        private readonly TriggerDelivery $delivery,
        private readonly ZoneService $zones,
    ) {}

    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $this->delivery->fresh();
        $this->popularity = [];
        $sent = 0;

        Customer::query()
            ->with('user')
            ->whereIn('id', Order::withoutGlobalScopes()->select('customer_id')
                ->where('status', OrderStatus::Delivered)
                ->where('delivered_at', '>=', $now->subDays(self::ACTIVE_DAYS)))
            ->chunkById(500, function ($customers) use ($now, &$sent) {
                foreach ($customers as $customer) {
                    /** @var Customer $customer */
                    if ($this->handle($customer, $now)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    private function handle(Customer $customer, CarbonImmutable $now): bool
    {
        $counts = Order::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('status', OrderStatus::Delivered)
            ->selectRaw('company_id, brand_id, count(*) as delivered')
            ->groupBy('company_id', 'brand_id')
            ->get()
            ->sortByDesc('delivered');
        $top = $counts->first();
        if ($top === null) {
            return false;
        }

        $companyId = (int) $top->getAttribute('company_id');
        $fromBrandId = (int) $top->getAttribute('brand_id');
        $gate = $this->delivery->campaign(CampaignTrigger::CrossBrand, $companyId, $fromBrandId);
        if ($gate === null || (int) $top->getAttribute('delivered') < max(1, (int) ($gate->params['after_orders'] ?? 3))) {
            return false;
        }

        $tried = array_values(Order::withoutGlobalScopes()->where('customer_id', $customer->id)->distinct()->pluck('brand_id')->map(fn ($id) => (int) $id)->all());
        $target = $this->bestBrand($customer, $companyId, $tried, $now);
        if ($target === null) {
            return false;
        }

        $campaign = $this->delivery->campaign(CampaignTrigger::CrossBrand, $companyId, $target->id);
        $from = Brand::withoutGlobalScopes()->find($fromBrandId);
        if ($campaign === null || $from === null) {
            return false;
        }

        $outcome = $this->delivery->deliver(
            campaign: $campaign,
            customer: $customer,
            dedupeKey: 'cross:'.$target->id,
            vars: [
                'brand' => TriggerDelivery::brandName($target, $customer),
                'from_brand' => TriggerDelivery::brandName($from, $customer),
            ],
            link: '/b/'.$target->slug,
            brandId: $target->id,
            reward: $campaign->reward,
            variants: $campaign->reward === null ? [] : ['reward'],
            now: $now,
        );

        return $outcome === SendOutcome::Sent;
    }

    /**
     * @param  list<int>  $tried  brand ids the customer ever ordered from
     */
    public function bestBrand(Customer $customer, int $companyId, array $tried, ?CarbonImmutable $now = null): ?Brand
    {
        $now ??= CarbonImmutable::now();
        $point = self::location($customer);

        /** @var Collection<int, float> $distance brand id → nearest serving branch (km) */
        $distance = collect();
        if ($point !== null) {
            foreach ($this->zones->branchesCovering($point[0], $point[1]) as $match) {
                $branch = $match['branch'];
                if ($branch->company_id === $companyId && $branch->brand->is_active && ! in_array($branch->brand_id, $tried, true)) {
                    $distance[$branch->brand_id] = min($distance[$branch->brand_id] ?? INF, $match['distance_km']);
                }
            }
            if ($distance->isEmpty()) {
                return null;
            }
        }

        $candidates = Brand::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->whereNotIn('id', $tried)
            ->when($point !== null, fn ($q) => $q->whereIn('id', $distance->keys()->all()))
            ->get();

        $popular = $this->popularity($companyId, $now);

        return $candidates
            ->sortBy(fn (Brand $b) => [-($popular[$b->id] ?? 0), $distance[$b->id] ?? 0.0, $b->sort, $b->id])
            ->first();
    }

    /**
     * Where the customer is: default address, else latest address, else the
     * latest delivery point.
     *
     * @return array{0: float, 1: float}|null
     */
    public static function location(Customer $customer): ?array
    {
        $address = Address::query()->where('customer_id', $customer->id)->orderByDesc('is_default')->orderByDesc('id')->first();
        if ($address !== null) {
            return [$address->lat, $address->lng];
        }

        $order = Order::withoutGlobalScopes()->where('customer_id', $customer->id)
            ->whereNotNull('delivery_lat')->latest('id')->first(['delivery_lat', 'delivery_lng']);

        return $order === null || $order->delivery_lng === null ? null : [(float) $order->delivery_lat, $order->delivery_lng];
    }

    /** @return array<int, int> brand id → delivered orders in the last 30 days */
    private function popularity(int $companyId, CarbonImmutable $now): array
    {
        return $this->popularity[$companyId] ??= Order::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('status', OrderStatus::Delivered)
            ->where('delivered_at', '>=', $now->subDays(self::POPULAR_DAYS))
            ->selectRaw('brand_id, count(*) as delivered')
            ->groupBy('brand_id')
            ->pluck('delivered', 'brand_id')
            ->mapWithKeys(fn ($count, $brandId) => [(int) $brandId => (int) $count])
            ->all();
    }
}

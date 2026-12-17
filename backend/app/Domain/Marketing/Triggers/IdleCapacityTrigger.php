<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Customers\Models\Address;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CampaignConfig;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Models\TriggerAttempt;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Orders\Support\BranchLoad;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Idle-capacity flash offer. Every few minutes each live branch is looked
 * at: open (not busy, paused or closed) inside its hours, with its kitchen
 * load (BranchLoad) below `load_below_percent` of capacity. Once it has been
 * that quiet for `for_minutes` in a row, customers with a saved address
 * inside the branch's delivery zone get a voucher for that branch that runs
 * out after `offer_minutes`.
 *
 * Zone check as ZoneService does it on any database: bounding box in SQL,
 * exact point-in-polygon in PHP.
 *
 * Limits: max once a day per customer (the campaign cooldown, 24 h, and
 * dedupe per offer), marketing.idle_capacity_max_per_day offers per branch
 * per local day, marketing.idle_capacity_max_recipients customers per offer
 * (most recent customers first). After an offer the branch has to be quiet
 * for another `for_minutes` (and the offer must have run out) before the next.
 *
 * Voucher: the campaign's reward, else marketing.idle_capacity_percent %.
 * Vars: name, brand, branch, minutes (+ coupon vars). Link /b/{slug}.
 */
final class IdleCapacityTrigger implements Trigger
{
    public function __construct(
        private readonly TriggerDelivery $delivery,
        private readonly BranchLoad $load,
        private readonly SettingsService $settings,
        private readonly Cache $cache,
    ) {}

    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $this->delivery->fresh();
        $sent = 0;

        Branch::withoutGlobalScopes()->with('brand')->where('is_active', true)->whereNotNull('delivery_zone')
            ->orderBy('id')
            ->each(function (Branch $branch) use ($now, &$sent) {
                $sent += $this->handle($branch, $now);
            });

        return $sent;
    }

    /** @return int messages sent for this branch */
    public function handle(Branch $branch, CarbonImmutable $now): int
    {
        $campaign = $this->delivery->campaign(CampaignTrigger::IdleCapacity, $branch->company_id, $branch->brand_id);
        $sinceKey = 'marketing:idle:since:'.$branch->id;

        if ($campaign === null || ! $branch->brand->is_active || ! $this->isIdle($branch, $campaign, $now)) {
            $this->cache->forget($sinceKey);

            return 0;
        }

        $since = $this->cache->get($sinceKey);
        if (! is_int($since)) {
            $this->cache->put($sinceKey, $now->getTimestamp(), $now->addDay());

            return 0;
        }

        $forMinutes = max(1, (int) ($campaign->params['for_minutes'] ?? 20));
        $offerUntil = $this->cache->get('marketing:idle:offer_until:'.$branch->id);
        if ($now->getTimestamp() - $since < $forMinutes * 60 || (is_int($offerUntil) && $offerUntil > $now->getTimestamp())) {
            return 0;
        }

        if ($this->offersToday($branch, $now) >= max(0, (int) $this->settings->get('marketing.idle_capacity_max_per_day', $branch->settingScope(), 2))) {
            return 0;
        }

        return $this->offer($branch, $campaign, $now);
    }

    public function isIdle(Branch $branch, CampaignConfig $campaign, CarbonImmutable $now): bool
    {
        $threshold = (int) ($campaign->params['load_below_percent'] ?? 30);

        return $branch->effectiveStatus($now) === BranchStatus::Open
            && $branch->acceptsOrdersAt($now)
            && $this->load->ratio($branch) * 100 < $threshold;
    }

    /**
     * Customers with a saved address inside the branch's zone, most recent
     * customers first.
     *
     * @return list<int> customer ids
     */
    public function customersInZone(Branch $branch, int $limit): array
    {
        if ($branch->zone_min_lat === null || $branch->zone_max_lat === null || $branch->zone_min_lng === null || $branch->zone_max_lng === null) {
            return [];
        }

        $inside = Address::query()
            ->whereBetween('lat', [$branch->zone_min_lat, $branch->zone_max_lat])
            ->whereBetween('lng', [$branch->zone_min_lng, $branch->zone_max_lng])
            ->get(['id', 'customer_id', 'lat', 'lng'])
            ->filter(fn (Address $a) => $branch->coversPoint($a->lat, $a->lng))
            ->pluck('customer_id')
            ->unique()
            ->values()
            ->all();

        return array_values(Customer::query()->whereIn('id', $inside)
            ->orderByRaw('last_order_at is null')->orderByDesc('last_order_at')->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }

    private function offer(Branch $branch, CampaignConfig $campaign, CarbonImmutable $now): int
    {
        $scope = $branch->settingScope();
        $offerMinutes = max(5, (int) ($campaign->params['offer_minutes'] ?? 90));
        $limit = max(1, (int) $this->settings->get('marketing.idle_capacity_max_recipients', $scope, 300));
        $reward = $campaign->reward ?? new CouponSpec(
            CouponType::Percent->value,
            min(100, max(1, (int) $this->settings->get('marketing.idle_capacity_percent', $scope, 15))),
            validDays: 0,
        );
        $until = $now->addMinutes($offerMinutes);
        $dedupe = 'idle:'.$branch->id.':'.$now->format('YmdHi');

        // The next offer needs a fresh quiet spell after this one has run out.
        $this->cache->put('marketing:idle:since:'.$branch->id, $until->getTimestamp(), $until->addDay());
        $this->cache->put('marketing:idle:offer_until:'.$branch->id, $until->getTimestamp(), $until);

        $sent = 0;
        foreach (array_chunk($this->customersInZone($branch, $limit), 200) as $ids) {
            foreach (Customer::query()->with('user')->whereIn('id', $ids)->get() as $customer) {
                $outcome = $this->delivery->deliver(
                    campaign: $campaign,
                    customer: $customer,
                    dedupeKey: $dedupe,
                    vars: [
                        'brand' => TriggerDelivery::brandName($branch->brand, $customer),
                        'branch' => (string) $branch->localized('name', TriggerDelivery::locale($customer)),
                        'minutes' => $offerMinutes,
                    ],
                    link: '/b/'.$branch->brand->slug,
                    brandId: $branch->brand_id,
                    branchId: $branch->id,
                    reward: $reward,
                    tweakCoupon: function (Coupon $coupon) use ($now, $until): void {
                        $coupon->forceFill(['starts_at' => $now, 'expires_at' => $until]);
                    },
                    now: $now,
                );
                if ($outcome === SendOutcome::Sent) {
                    $sent++;
                }
            }
        }

        return $sent;
    }

    /** Offers this branch made since its local midnight. */
    private function offersToday(Branch $branch, CarbonImmutable $now): int
    {
        return TriggerAttempt::query()
            ->where('trigger', CampaignTrigger::IdleCapacity->value)
            ->where('branch_id', $branch->id)
            ->where('attempted_at', '>=', $now->setTimezone($branch->timezone)->startOfDay()->utc())
            ->distinct()
            ->count('dedupe_key');
    }
}

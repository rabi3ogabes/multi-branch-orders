<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CampaignConfig;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;

/**
 * Win-back: no order for N days → that step's personal percent voucher for
 * the brand of their last order, escalating along the campaign's `steps`
 * (default 14 / 30 / 60 days → 10 / 15 / 25 %).
 *
 * The step is the highest one whose days have passed, so a customer who is
 * found late gets that step only. The last step stays open for 30 days; then
 * the customer is left in peace until they order again. Each step fires once
 * per lapse: dedupe "winback:{days}:{date of the last order}".
 *
 * The voucher: the campaign's reward with the step's percent, else
 * percent/7 days. A step at 0 % sends the plain variant without a voucher.
 * Vars: name, brand, percent, step (+ coupon vars). Link /b/{slug}.
 */
final class WinBackTrigger implements Trigger
{
    public const LAST_STEP_OPEN_DAYS = 30;

    public function __construct(private readonly TriggerDelivery $delivery) {}

    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $this->delivery->fresh();
        $sent = 0;

        Customer::query()
            ->with('user')
            ->whereNotNull('last_order_at')
            ->where('last_order_at', '<=', $now->subDays(1))
            ->where('last_order_at', '>=', $now->subDays(400))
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
        $last = Order::withoutGlobalScopes()->with('brand')->where('customer_id', $customer->id)->latest('id')->first();
        if ($last === null || $customer->last_order_at === null || ! $last->brand->is_active) {
            return false;
        }

        $campaign = $this->delivery->campaign(CampaignTrigger::WinBack, $last->company_id, $last->brand_id);
        if ($campaign === null) {
            return false;
        }

        $days = (int) floor($customer->last_order_at->diffInDays($now));
        $step = self::stepFor($campaign, $days);
        if ($step === null) {
            return false;
        }

        $dedupe = 'winback:'.$step['days'].':'.$customer->last_order_at->toDateString();
        $reward = $step['percent'] > 0 ? self::reward($campaign, $step['percent']) : null;

        $outcome = $this->delivery->deliver(
            campaign: $campaign,
            customer: $customer,
            dedupeKey: $dedupe,
            vars: [
                'brand' => TriggerDelivery::brandName($last->brand, $customer),
                'percent' => $step['percent'],
                'step' => $step['index'],
            ],
            link: '/b/'.$last->brand->slug,
            brandId: $last->brand_id,
            reward: $reward,
            variants: $reward === null ? ['plain'] : ['steps.'.$step['index']],
            now: $now,
        );

        return $outcome === SendOutcome::Sent;
    }

    /**
     * The step for this many days without an order (1-based index), or null.
     *
     * @return array{index: int, days: int, percent: int}|null
     */
    public static function stepFor(CampaignConfig $campaign, int $days): ?array
    {
        $steps = [];
        foreach ((array) ($campaign->params['steps'] ?? []) as $row) {
            if (is_array($row) && (int) ($row['days'] ?? 0) > 0) {
                $steps[] = ['days' => (int) $row['days'], 'percent' => min(100, max(0, (int) ($row['percent'] ?? 0)))];
            }
        }
        usort($steps, fn (array $a, array $b) => $a['days'] <=> $b['days']);

        $found = null;
        foreach ($steps as $i => $step) {
            if ($days >= $step['days']) {
                $found = ['index' => $i + 1, ...$step];
            }
        }

        $isLast = $found !== null && $found['index'] === count($steps);
        if ($isLast && $days > $found['days'] + self::LAST_STEP_OPEN_DAYS) {
            return null;
        }

        return $found;
    }

    private static function reward(CampaignConfig $campaign, int $percent): CouponSpec
    {
        $base = $campaign->reward;

        return new CouponSpec(
            type: CouponType::Percent->value,
            value: $percent,
            maxDiscount: $base?->maxDiscount,
            minSubtotal: $base->minSubtotal ?? 0,
            validDays: $base->validDays ?? 7,
        );
    }
}

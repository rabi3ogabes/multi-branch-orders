<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Ratings;
use Carbon\CarbonImmutable;

/**
 * Rating request: `after_minutes` after an order is delivered, ask the
 * customer to rate it (once per order: dedupe "order:{id}"). Orders already
 * rated are skipped; after a day the moment has passed. Skips the weekly cap
 * (CampaignTrigger::countsTowardCap) but not quiet hours.
 *
 * Push data type `rating.request`; link /orders/{code}?rate=1.
 * Vars: name, brand, order (the order code).
 */
final class RatingRequestTrigger implements Trigger
{
    public const PUSH_TYPE = 'rating.request';

    public const MAX_AGE_HOURS = 24;

    public function __construct(private readonly TriggerDelivery $delivery) {}

    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $this->delivery->fresh();
        $sent = 0;

        Order::withoutGlobalScopes()
            ->with(['brand', 'customer.user'])
            ->where('status', OrderStatus::Delivered)
            ->whereBetween('delivered_at', [$now->subHours(self::MAX_AGE_HOURS), $now])
            ->whereDoesntHave('rating')
            ->chunkById(200, function ($orders) use ($now, &$sent) {
                foreach ($orders as $order) {
                    /** @var Order $order */
                    if ($this->handle($order, $now)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    private function handle(Order $order, CarbonImmutable $now): bool
    {
        $campaign = $this->delivery->campaign(CampaignTrigger::RatingRequest, $order->company_id, $order->brand_id);
        if ($campaign === null || $order->delivered_at === null) {
            return false;
        }

        $after = max(0, (int) ($campaign->params['after_minutes'] ?? 20));
        if ($order->delivered_at->addMinutes($after)->greaterThan($now) || ! Ratings::canRate($order, $now, false)) {
            return false;
        }

        $customer = $order->customer;
        $outcome = $this->delivery->deliver(
            campaign: $campaign,
            customer: $customer,
            dedupeKey: 'order:'.$order->id,
            vars: [
                'brand' => TriggerDelivery::brandName($order->brand, $customer),
                'order' => $order->code,
            ],
            link: '/orders/'.$order->code.'?rate=1',
            brandId: $order->brand_id,
            branchId: $order->branch_id,
            pushType: self::PUSH_TYPE,
            now: $now,
        );

        return $outcome === SendOutcome::Sent;
    }
}

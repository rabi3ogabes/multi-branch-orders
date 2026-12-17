<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;

/**
 * Welcome: `delay_minutes` after a customer's first delivered order, a thank
 * you with their referral code (and the campaign's voucher for that brand,
 * if it has one). Once per customer (dedupe "welcome"). An order delivered
 * more than three days ago is history, not a welcome.
 *
 * Vars: name, brand, referral_code (+ coupon vars). Link /wallet.
 */
final class WelcomeTrigger implements Trigger
{
    public const LOOKBACK_DAYS = 3;

    public function __construct(private readonly TriggerDelivery $delivery) {}

    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $this->delivery->fresh();
        $sent = 0;

        Order::withoutGlobalScopes()
            ->with(['brand', 'customer.user'])
            ->where('status', OrderStatus::Delivered)
            ->whereBetween('delivered_at', [$now->subDays(self::LOOKBACK_DAYS), $now])
            ->orderBy('id')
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
        $customer = $order->customer;
        if ($this->delivery->settled(CampaignTrigger::Welcome, $customer->id, 'welcome') || ! self::isFirstDelivery($order)) {
            return false;
        }

        $campaign = $this->delivery->campaign(CampaignTrigger::Welcome, $order->company_id, $order->brand_id);
        $delay = max(0, (int) ($campaign?->params['delay_minutes'] ?? 60));
        if ($campaign === null || $order->delivered_at === null || $order->delivered_at->addMinutes($delay)->greaterThan($now)) {
            return false;
        }

        $outcome = $this->delivery->deliver(
            campaign: $campaign,
            customer: $customer,
            dedupeKey: 'welcome',
            vars: [
                'brand' => TriggerDelivery::brandName($order->brand, $customer),
                'referral_code' => $customer->referral_code,
            ],
            link: '/wallet',
            brandId: $order->brand_id,
            reward: $campaign->reward,
            variants: $campaign->reward === null ? [] : ['reward'],
            now: $now,
        );

        return $outcome === SendOutcome::Sent;
    }

    /** No other order of this customer was delivered before this one. */
    public static function isFirstDelivery(Order $order): bool
    {
        return ! Order::withoutGlobalScopes()
            ->where('customer_id', $order->customer_id)
            ->whereKeyNot($order->id)
            ->whereNotNull('delivered_at')
            ->where('delivered_at', '<', $order->delivered_at)
            ->exists();
    }
}

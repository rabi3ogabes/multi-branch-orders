<?php

namespace App\Domain\Marketing\Attribution;

use App\Domain\Marketing\Models\CampaignConversion;
use App\Domain\Marketing\Models\CampaignMessage;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Credits orders to campaign messages and keeps their revenue current.
 *
 * When an order is placed it is credited to, in this order:
 *   1. the message whose personal coupon the order redeemed (any age);
 *   2. else the customer's most recently opened message, opened within
 *      `marketing.attribution_hours` before the order.
 * Revenue is the order total once delivered; a cancelled, rejected, failed
 * or refunded order keeps its conversion with 0 revenue.
 */
final class Attribution
{
    public function attribute(Order $order): ?CampaignConversion
    {
        $existing = CampaignConversion::query()->where('order_id', $order->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        [$message, $via] = $this->source($order);
        if ($message === null) {
            return null;
        }

        try {
            return CampaignConversion::query()->create([
                'order_id' => $order->id,
                'campaign_message_id' => $message->id,
                'via' => $via,
                'status' => CampaignConversion::PENDING,
                'revenue_minor' => 0,
                'attributed_at' => CarbonImmutable::now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return CampaignConversion::query()->where('order_id', $order->id)->first();
        }
    }

    /** Delivered: revenue is the order total. Cancelled in any way: 0. */
    public function settle(Order $order, OrderStatus $status): void
    {
        if ($status === OrderStatus::Delivered) {
            CampaignConversion::query()->where('order_id', $order->id)
                ->update(['status' => CampaignConversion::DELIVERED, 'revenue_minor' => $order->total, 'updated_at' => CarbonImmutable::now()]);

            return;
        }

        if ($status->isCancellation() || $status === OrderStatus::FailedDelivery || $status === OrderStatus::Refunded) {
            CampaignConversion::query()->where('order_id', $order->id)
                ->update(['status' => CampaignConversion::CANCELLED, 'revenue_minor' => 0, 'updated_at' => CarbonImmutable::now()]);
        }
    }

    /**
     * @return array{0: CampaignMessage|null, 1: string}
     */
    private function source(Order $order): array
    {
        if ($order->coupon_id !== null) {
            $byCoupon = CampaignMessage::query()
                ->where('coupon_id', $order->coupon_id)
                ->where('customer_id', $order->customer_id)
                ->latest('id')
                ->first();

            if ($byCoupon !== null) {
                return [$byCoupon, CampaignConversion::VIA_COUPON];
            }
        }

        $placedAt = $order->created_at;
        $hours = max(0, (int) config('marketing.attribution_hours', 48));

        $opened = CampaignMessage::query()
            ->where('customer_id', $order->customer_id)
            ->whereNotNull('opened_at')
            ->where('opened_at', '<=', $placedAt)
            ->where('opened_at', '>=', $placedAt->subHours($hours))
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->first();

        return [$opened, CampaignConversion::VIA_OPEN];
    }
}

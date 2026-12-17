<?php

namespace App\Domain\Loyalty\Listeners;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\Referrals;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;

/**
 * Points follow the order:
 * - delivered (also pickup orders collected at the counter): earn, and pay
 *   the referral bonuses on a referred customer's first delivery;
 * - cancelled or rejected: redeemed points come back;
 * - refunded: earned and redeemed points are both undone.
 * Runs in-process right after the status change commits; every step is
 * idempotent.
 */
final class ApplyLoyaltyOnStatusChange
{
    public function __construct(
        private readonly LoyaltyService $loyalty,
        private readonly Referrals $referrals,
    ) {}

    public function handle(OrderStatusChanged $event): void
    {
        $order = Order::withoutGlobalScopes()->find($event->order->id);
        if ($order === null) {
            return;
        }

        if ($event->to === OrderStatus::Delivered) {
            $this->loyalty->earn($order);
            $this->referrals->payOut($order);
        } elseif ($event->to->isCancellation() && $order->points_redeemed > 0) {
            $this->loyalty->reverse($order, $event->to->value);
        } elseif ($event->to === OrderStatus::Refunded) {
            $this->loyalty->reverse($order, $event->to->value);
        }
    }
}

<?php

namespace App\Domain\Loyalty\Listeners;

use App\Domain\Loyalty\Badges\Badges;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;

/**
 * A delivery may complete badges: award them (once each) with their bonus.
 */
final class AwardBadgesOnDelivery
{
    public function __construct(private readonly Badges $badges) {}

    public function handle(OrderStatusChanged $event): void
    {
        if ($event->to !== OrderStatus::Delivered) {
            return;
        }
        $order = Order::withoutGlobalScopes()->find($event->order->id);
        if ($order !== null) {
            $this->badges->award($order);
        }
    }
}

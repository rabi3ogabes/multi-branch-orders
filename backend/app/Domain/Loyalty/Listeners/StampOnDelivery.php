<?php

namespace App\Domain\Loyalty\Listeners;

use App\Domain\Loyalty\Stamps\StampCards;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;

/**
 * Stamp cards follow the order: a delivery stamps every card it qualifies
 * for (and may fill one); a refund takes its stamps back. Idempotent.
 */
final class StampOnDelivery
{
    public function __construct(private readonly StampCards $cards) {}

    public function handle(OrderStatusChanged $event): void
    {
        if ($event->to !== OrderStatus::Delivered && $event->to !== OrderStatus::Refunded) {
            return;
        }
        $order = Order::withoutGlobalScopes()->find($event->order->id);
        if ($order === null) {
            return;
        }

        if ($event->to === OrderStatus::Delivered) {
            $this->cards->stamp($order);
        } else {
            $this->cards->unstamp($order);
        }
    }
}

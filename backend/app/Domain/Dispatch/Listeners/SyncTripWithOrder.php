<?php

namespace App\Domain\Dispatch\Listeners;

use App\Domain\Dispatch\TripFlow;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;

/**
 * Keeps trips in step with the kitchen: an order that becomes ready on a
 * trip that already has a driver goes to driver_assigned (or straight on to
 * driver_at_branch when the driver is waiting there); an order cancelled
 * before pickup leaves its trip. Runs in-process, right after the status
 * change commits.
 */
final class SyncTripWithOrder
{
    public function __construct(private readonly TripFlow $flow) {}

    public function handle(OrderStatusChanged $event): void
    {
        $order = $event->order;
        if ($order->trip_id === null) {
            return;
        }

        if ($event->to === OrderStatus::Ready && $event->from !== null && in_array($event->from, [OrderStatus::Accepted, OrderStatus::Preparing], true)) {
            $this->flow->orderReady($order->refresh());
        } elseif ($event->to->isCancellation()) {
            $this->flow->detachOrder($order->refresh());
        }
    }
}

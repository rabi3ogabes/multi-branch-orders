<?php

namespace App\Domain\Tracking\Listeners;

use App\Domain\Orders\Events\OrderRerouted;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Tracking\Events\TrackingUpdated;

/**
 * Every status change and reroute is pushed to the order's public
 * tracking channel.
 */
final class BroadcastTrackingUpdate
{
    public function handle(OrderStatusChanged|OrderRerouted $event): void
    {
        $order = Order::withoutGlobalScopes()->find($event->order->id);
        if ($order === null || $order->tracking_token === null) {
            return;
        }

        TrackingUpdated::dispatch($order);
    }
}

<?php

namespace App\Domain\Tracking\Listeners;

use App\Domain\Dispatch\Events\DriverLocationUpdated;
use App\Domain\Orders\Models\Order;
use App\Domain\Tracking\DriverCard;
use App\Domain\Tracking\Events\TrackingDriverMoved;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * A driver on a trip moved: show it on each of the trip's tracking pages,
 * at most once per 5 seconds per order (the driver app may report every
 * few seconds; the page doesn't need more).
 */
final class BroadcastDriverPosition
{
    public const EVERY_SECONDS = 5;

    public function __construct(private readonly Cache $cache) {}

    public function handle(DriverLocationUpdated $event): void
    {
        if ($event->tripId === null) {
            return;
        }

        $orders = Order::withoutGlobalScopes()
            ->where('trip_id', $event->tripId)
            ->where('driver_id', $event->driver->user_id)
            ->whereIn('status', DriverCard::window())
            ->whereNotNull('tracking_token')
            ->get(['id', 'tracking_token']);

        foreach ($orders as $order) {
            if ($this->cache->add('tracking:driver:'.$order->id, true, self::EVERY_SECONDS)) {
                TrackingDriverMoved::dispatch(
                    (string) $order->tracking_token,
                    $event->lat,
                    $event->lng,
                    $event->at->toIso8601ZuluString(),
                );
            }
        }
    }
}

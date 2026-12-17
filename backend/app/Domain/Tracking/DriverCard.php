<?php

namespace App\Domain\Tracking;

use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;

/**
 * Who is bringing the order, for the customer: shown from the moment a
 * driver is assigned until the order is finished.
 */
final class DriverCard
{
    /**
     * Statuses during which the customer sees the driver.
     *
     * @return list<OrderStatus>
     */
    public static function window(): array
    {
        return [
            OrderStatus::DriverAssigned, OrderStatus::DriverAtBranch, OrderStatus::PickedUp,
            OrderStatus::OnTheWay, OrderStatus::Arrived,
        ];
    }

    public static function visible(Order $order): bool
    {
        return $order->driver_id !== null && in_array($order->status, self::window(), true);
    }

    /**
     * @return array{name: string, phone: string|null, vehicle: string|null, rating?: float, location: array{lat: float, lng: float, updated_at: string|null}|null}|null
     */
    public static function for(Order $order, bool $withRating = true): ?array
    {
        if (! self::visible($order)) {
            return null;
        }

        $driver = Driver::withoutGlobalScopes()->with('user')->where('user_id', $order->driver_id)->first();
        if ($driver === null) {
            return null;
        }

        $card = [
            'name' => (string) strtok(trim($driver->user->name).' ', ' '),
            'phone' => $driver->user->phone,
            'vehicle' => $driver->vehicle->value,
        ];
        if ($withRating) {
            $card['rating'] = $driver->rating;
        }
        $card['location'] = $driver->hasLocation() ? [
            'lat' => (float) $driver->last_lat,
            'lng' => (float) $driver->last_lng,
            'updated_at' => $driver->last_seen_at?->toIso8601ZuluString(),
        ] : null;

        return $card;
    }
}

<?php

namespace App\Domain\Tracking;

use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Illuminate\Support\Collection;

/**
 * Who is bringing the order, for the customer: shown from the moment a
 * driver is assigned until the order is finished.
 */
final class DriverCard
{
    /** Where preload() leaves each order's driver profile. */
    private const RELATION = 'driverCardProfile';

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
     * Load the drivers of every order in a list in one query, so for() asks
     * nothing per order (customer order list, "on its way" strip).
     *
     * @param  Collection<int, Order>  $orders
     */
    public static function preload(Collection $orders): void
    {
        $visible = $orders->filter(fn (Order $order) => self::visible($order));
        if ($visible->isEmpty()) {
            return;
        }

        $drivers = Driver::withoutGlobalScopes()->with('user')
            ->whereIn('user_id', $visible->map(fn (Order $order) => (int) $order->driver_id)->unique()->values()->all())
            ->get()
            ->keyBy('user_id');

        foreach ($visible as $order) {
            $order->setRelation(self::RELATION, $drivers->get((int) $order->driver_id));
        }
    }

    /**
     * @return array{name: string, phone: string|null, vehicle: string|null, rating?: float, location: array{lat: float, lng: float, updated_at: string|null}|null}|null
     */
    public static function for(Order $order, bool $withRating = true): ?array
    {
        if (! self::visible($order)) {
            return null;
        }

        $driver = $order->relationLoaded(self::RELATION)
            ? $order->getRelation(self::RELATION)
            : Driver::withoutGlobalScopes()->with('user')->where('user_id', $order->driver_id)->first();
        if (! $driver instanceof Driver) {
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

    /**
     * Who is bringing the order, for the branch: the full name and phone, so
     * the counter knows who to hand it to and can call them.
     *
     * @return array{id: int, name: string, phone: string|null, vehicle: string}|null
     */
    public static function forStaff(Order $order): ?array
    {
        if (! self::visible($order)) {
            return null;
        }

        $driver = $order->relationLoaded(self::RELATION)
            ? $order->getRelation(self::RELATION)
            : Driver::withoutGlobalScopes()->with('user')->where('user_id', $order->driver_id)->first();
        if (! $driver instanceof Driver) {
            return null;
        }

        return [
            'id' => $driver->id,
            'name' => trim($driver->user->name),
            'phone' => $driver->user->phone,
            'vehicle' => $driver->vehicle->value,
        ];
    }
}

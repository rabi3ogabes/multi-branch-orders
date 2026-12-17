<?php

namespace App\Domain\Dispatch;

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Orders\Models\Order;

/**
 * Which orders ride together, and in what order the stops are visited.
 *
 * An order may join a trip when: same branch; the trip is pending, offering,
 * or assigned with the driver not yet at the branch; it has fewer than
 * max_orders_per_trip (≤ 3) orders; every ready_at is within 5 minutes of the
 * others; every drop-off bearing from the branch is within 25° of the
 * others; and the nearest-neighbour route through all stops takes at most
 * max_batch_detour_minutes longer than driving straight to its first stop.
 */
final class Batcher
{
    public const READY_WINDOW_SECONDS = 300;

    public const MAX_BEARING_SPREAD = 25.0;

    /**
     * @param  iterable<Order>  $tripOrders  the trip's current orders
     */
    public function canJoin(Trip $trip, iterable $tripOrders, Order $order, Branch $branch, DispatchSettings $settings): bool
    {
        $joinable = $trip->status->isUnassigned()
            || ($trip->status === TripStatus::Assigned && $trip->arrived_branch_at === null);

        return $joinable && $this->compatible($tripOrders, $order, $branch, $settings);
    }

    /**
     * The batching rules without the trip-status rule.
     *
     * @param  iterable<Order>  $tripOrders
     */
    public function compatible(iterable $tripOrders, Order $order, Branch $branch, DispatchSettings $settings): bool
    {
        $existing = [];
        foreach ($tripOrders as $o) {
            $existing[] = $o;
        }

        if ($order->branch_id !== $branch->id || ! $this->hasDropOff($order)) {
            return false;
        }
        if (count($existing) + 1 > $settings->maxOrdersPerTrip) {
            return false;
        }

        $bearing = $this->bearingFrom($branch, $order);
        foreach ($existing as $other) {
            if ($other->branch_id !== $branch->id || ! $this->hasDropOff($other)) {
                return false;
            }
            if (! $this->readyTogether($order, $other)) {
                return false;
            }
            if (Geo::angleBetween($bearing, $this->bearingFrom($branch, $other)) > self::MAX_BEARING_SPREAD) {
                return false;
            }
        }

        return $this->detourSeconds($branch, [...$existing, $order]) <= $settings->maxBatchDetourMinutes * 60;
    }

    /**
     * Stops in nearest-neighbour order from the branch.
     *
     * @param  iterable<Order>  $orders
     * @return list<Order>
     */
    public function sequence(Branch $branch, iterable $orders): array
    {
        $left = [];
        foreach ($orders as $order) {
            $left[] = $order;
        }

        $route = [];
        [$lat, $lng] = [$branch->lat, $branch->lng];
        while ($left !== []) {
            $bestIndex = 0;
            $bestKm = INF;
            foreach ($left as $i => $order) {
                $km = Geo::distanceKm($lat, $lng, (float) $order->delivery_lat, (float) $order->delivery_lng);
                if ($km < $bestKm) {
                    [$bestIndex, $bestKm] = [$i, $km];
                }
            }
            $next = $left[$bestIndex];
            $route[] = $next;
            array_splice($left, $bestIndex, 1);
            [$lat, $lng] = [(float) $next->delivery_lat, (float) $next->delivery_lng];
        }

        return $route;
    }

    /**
     * Straight-line km from the branch through every stop, in route order.
     *
     * @param  list<Order>  $route
     */
    public function routeStraightKm(Branch $branch, array $route): float
    {
        $km = 0.0;
        [$lat, $lng] = [$branch->lat, $branch->lng];
        foreach ($route as $order) {
            $km += Geo::distanceKm($lat, $lng, (float) $order->delivery_lat, (float) $order->delivery_lng);
            [$lat, $lng] = [(float) $order->delivery_lat, (float) $order->delivery_lng];
        }

        return $km;
    }

    /**
     * Planned road km for the trip (branch → stops), as paid.
     *
     * @param  iterable<Order>  $orders
     */
    public function plannedKm(Branch $branch, iterable $orders): float
    {
        return round(Geo::roadKm($this->routeStraightKm($branch, $this->sequence($branch, $orders))), 2);
    }

    /**
     * Route ETA through every stop minus the ETA straight to the first stop.
     *
     * @param  list<Order>  $orders
     */
    public function detourSeconds(Branch $branch, array $orders): int
    {
        $route = $this->sequence($branch, $orders);
        if (count($route) < 2) {
            return 0;
        }
        $first = $route[0];
        $direct = Geo::distanceKm($branch->lat, $branch->lng, (float) $first->delivery_lat, (float) $first->delivery_lng);

        return Geo::etaSeconds($this->routeStraightKm($branch, $route)) - Geo::etaSeconds($direct);
    }

    public function bearingFrom(Branch $branch, Order $order): float
    {
        return Geo::bearing($branch->lat, $branch->lng, (float) $order->delivery_lat, (float) $order->delivery_lng);
    }

    private function readyTogether(Order $a, Order $b): bool
    {
        if ($a->ready_at === null || $b->ready_at === null) {
            return true;
        }

        return abs($a->ready_at->getTimestamp() - $b->ready_at->getTimestamp()) <= self::READY_WINDOW_SECONDS;
    }

    private function hasDropOff(Order $order): bool
    {
        return $order->delivery_lat !== null && $order->delivery_lng !== null;
    }
}

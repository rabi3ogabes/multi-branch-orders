<?php

namespace App\Domain\Dispatch\Presenters;

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\ArrivalCheck;
use App\Domain\Dispatch\DeliveryCode;
use App\Domain\Dispatch\Enums\NextAction;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Models\Order;

/**
 * The Trip resource the driver app works from (D5, D7–D12, `trip.updated`).
 * The server decides `next_action`, so the app shows one button.
 */
final class TripPresenter
{
    /** Relations present() reads. */
    public const RELATIONS = ['branch.brand', 'branch.company'];

    /**
     * @return array<string, mixed>
     */
    public static function present(Trip $trip): array
    {
        $trip->loadMissing(self::RELATIONS);
        $orders = self::orders($trip);
        $active = $trip->status->isActive();

        return [
            'id' => $trip->id,
            'status' => $trip->status->value,
            'assigned_at' => $trip->assigned_at?->toIso8601ZuluString(),
            'arrived_branch_at' => $trip->arrived_branch_at?->toIso8601ZuluString(),
            'picked_up_at' => $trip->picked_up_at?->toIso8601ZuluString(),
            'completed_at' => $trip->completed_at?->toIso8601ZuluString(),
            'earnings' => $trip->earnings,
            'currency' => $trip->branch->company->currency,
            'distance_km' => $trip->distance_km,
            'branch' => self::branch($trip->branch, withPhone: true),
            // "Arrived" works within this many metres of the stop; null when not checked.
            'arrival_radius_m' => ArrivalCheck::radiusForBranch($trip->branch),
            'next_action' => self::nextAction($trip, $orders)->value,
            'stops' => array_map(fn (Order $order) => self::stop($order, $active), $orders),
        ];
    }

    /**
     * @param  list<Order>  $orders  in stop order
     */
    public static function nextAction(Trip $trip, array $orders): NextAction
    {
        return match ($trip->status) {
            TripStatus::Pending, TripStatus::Offering, TripStatus::Assigned => NextAction::ArriveBranch,
            TripStatus::AtBranch => self::allAt($orders, OrderStatus::DriverAtBranch) ? NextAction::Pickup : NextAction::WaitReady,
            TripStatus::PickedUp => self::onTheRoad($orders),
            TripStatus::Completed, TripStatus::Cancelled => NextAction::Done,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function branch(Branch $branch, bool $withPhone): array
    {
        $branch->loadMissing('brand');
        $colors = $branch->brand->colors ?? [];

        return array_filter([
            'id' => $branch->id,
            'name' => $branch->localized('name'),
            'brand' => $branch->brand->localized('name'),
            'brand_color' => $colors['primary'] ?? null,
            'lat' => $branch->lat,
            'lng' => $branch->lng,
            'address' => $branch->localized('address') ?: null,
            'phone' => $withPhone ? $branch->phone : false,
        ], fn ($value) => $value !== false);
    }

    /**
     * @return list<Order>
     */
    public static function orders(Trip $trip): array
    {
        return array_values(Order::withoutGlobalScopes()
            ->where('trip_id', $trip->id)
            ->with('customer.user')
            ->withCount('items')
            ->orderBy('trip_sequence')
            ->orderBy('id')
            ->get()
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private static function stop(Order $order, bool $tripActive): array
    {
        $address = $order->delivery_address ?? [];
        $cash = $order->payment_method === PaymentMethod::Cash;

        return [
            'sequence' => $order->trip_sequence,
            'order_code' => $order->code,
            'status' => $order->status->value,
            'ready' => $order->ready_actual_at !== null,
            'customer' => [
                'name' => $order->customer->user->name,
                // The number given with the address, when there is one, is who answers at the door.
                'phone' => $tripActive ? (self::text($address['phone'] ?? null) ?? $order->customer->user->phone) : null,
            ],
            'address' => [
                'line' => $address['street'] ?? null,
                'area' => $address['area'] ?? null,
                'zone' => $address['zone'] ?? null,
                'building' => $address['building'] ?? null,
                'floor' => $address['floor'] ?? null,
                'apartment' => $address['apartment'] ?? null,
                'notes' => $address['directions'] ?? null,
                'car_plate' => self::text($address['car_plate'] ?? null),
                'lat' => $order->delivery_lat,
                'lng' => $order->delivery_lng,
            ],
            'payment_method' => $order->payment_method->value,
            // False where the admin turned the delivery code off: the driver just hands it over.
            'requires_code' => DeliveryCode::requiredFor($order),
            'total' => $order->total,
            'cash_to_collect' => $cash ? $order->total : 0,
            'items_count' => (int) $order->getAttribute('items_count'),
            'notes' => $order->notes,
            'arrived_at' => $order->arrived_at?->toIso8601ZuluString(),
            'delivered_at' => $order->delivered_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * @param  list<Order>  $orders
     */
    private static function allAt(array $orders, OrderStatus $status): bool
    {
        foreach ($orders as $order) {
            if ($order->status !== $status) {
                return false;
            }
        }

        return $orders !== [];
    }

    /**
     * @param  list<Order>  $orders
     */
    private static function onTheRoad(array $orders): NextAction
    {
        foreach ($orders as $order) {
            if ($order->status->isFinal()) {
                continue;
            }

            return $order->status === OrderStatus::Arrived ? NextAction::Deliver : NextAction::ArriveCustomer;
        }

        return NextAction::Done;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}

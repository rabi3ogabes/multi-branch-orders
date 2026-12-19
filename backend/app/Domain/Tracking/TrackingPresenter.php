<?php

namespace App\Domain\Tracking;

use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use Carbon\CarbonImmutable;

/**
 * The public tracking page (/t/{code}?k={token}): what anyone holding the
 * link may see. Never the customer's name, phone or address text; the
 * delivery code only while the order is still on its way.
 */
final class TrackingPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(Order $order, ?CarbonImmutable $now = null): array
    {
        $order->loadMissing(['brand', 'branch', 'items', 'events']);
        $final = $order->status->isFinal();

        return [
            'code' => $order->code,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'is_final' => $final,
            'type' => $order->type->value,
            'brand' => [
                'name' => $order->brand->localized('name'),
                'logo_url' => $order->brand->logo_path ? asset('storage/'.$order->brand->logo_path) : null,
                'colors' => $order->brand->colors ?? (object) [],
            ],
            'branch' => [
                'name' => $order->branch->localized('name'),
                'phone' => $order->branch->phone,
                'location' => ['lat' => $order->branch->lat, 'lng' => $order->branch->lng],
            ],
            'destination' => $order->isDelivery() && $order->delivery_lat !== null && $order->delivery_lng !== null
                ? ['lat' => $order->delivery_lat, 'lng' => $order->delivery_lng]
                : null,
            'drive_thru' => $order->type === OrderType::DriveThru
                ? ['on_the_way' => $order->customer_on_way_at !== null, 'arrived' => $order->customer_arrived_at !== null]
                : null,
            'eta' => self::eta($order, $now),
            'driver' => DriverCard::for($order, withRating: false),
            'delivery_code' => $final ? null : $order->delivery_otp,
            'timeline' => $order->events
                ->where('type', 'status')
                ->map(fn (OrderEvent $e) => [
                    'status' => $e->to_status,
                    'label' => __('orders.status.'.$e->to_status),
                    'at' => $e->created_at->toIso8601ZuluString(),
                ])->values()->all(),
            'items_count' => (int) $order->items->sum('quantity'),
            'total' => $order->total,
            'currency' => $order->currency,
            'realtime' => ['channel' => self::channel($order)],
        ];
    }

    /**
     * The `tracking.updated` broadcast.
     *
     * @return array{status: string, status_label: string, is_final: bool, eta: array{promised_at: string|null, minutes_left: int|null}, driver: array<string, mixed>|null}
     */
    public function update(Order $order, ?CarbonImmutable $now = null): array
    {
        return [
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'is_final' => $order->status->isFinal(),
            'eta' => self::eta($order, $now),
            'driver' => DriverCard::for($order, withRating: false),
        ];
    }

    /**
     * minutes_left = max(0, ceil((promised_at − now) / 60)); null without a
     * promise or once the order is finished. A drive-thru order the kitchen
     * holds until its customer sets off has no time yet.
     *
     * @return array{promised_at: string|null, minutes_left: int|null}
     */
    public static function eta(Order $order, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $promised = $order->isHeldForCustomer() ? null : $order->promised_at;

        return [
            'promised_at' => $promised?->toIso8601ZuluString(),
            'minutes_left' => $promised === null || $order->status->isFinal()
                ? null
                : (int) max(0, (int) ceil(($promised->getTimestamp() - $now->getTimestamp()) / 60)),
        ];
    }

    /** The public channel of one order's tracking link. */
    public static function channel(Order $order): string
    {
        return 'track.'.$order->tracking_token;
    }
}

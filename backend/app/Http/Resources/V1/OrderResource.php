<?php

namespace App\Http\Resources\V1;

use App\Domain\Dispatch\DeliveryCode;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Orders\DriveThru\CheckIns;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderItemOption;
use App\Domain\Orders\Ratings;
use App\Domain\Tracking\DriverCard;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One order as the customer or the branch sees it. The delivery code (the
 * customer reads it to the driver) is shown to the customer only, and so
 * are the tracking link, the rating, the driver card and the points. Load
 * `rating` and `loyaltyEntries` for lists to save a query per order.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    public bool $forCustomer = false;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'brand_id' => $this->brand_id,
            'brand' => $this->when($this->forCustomer && $this->resource->relationLoaded('brand'), fn () => [
                'id' => $this->brand->id,
                'slug' => $this->brand->slug,
                'name' => $this->brand->localized('name'),
                'logo_url' => $this->brand->logo_path ? asset('storage/'.$this->brand->logo_path) : null,
            ]),
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch->id,
                'name' => $this->branch->localized('name'),
                'phone' => $this->branch->phone,
                'location' => ['lat' => $this->branch->lat, 'lng' => $this->branch->lng],
            ]),
            'type' => $this->type->value,
            'channel' => $this->channel->value,
            'status' => $this->status->value,
            'status_label' => $this->resource->statusLabel(),
            'is_final' => $this->status->isFinal(),
            'can_cancel' => $this->forCustomer && $this->status->canMoveTo(OrderStatus::CancelledByCustomer),
            'money' => [
                'currency' => $this->currency,
                'subtotal' => $this->subtotal,
                'delivery_fee' => $this->delivery_fee,
                'discount' => $this->discount,
                'total' => $this->total,
            ],
            'payment' => [
                'method' => $this->payment_method->value,
                'status' => $this->payment_status->value,
            ],
            'delivery' => $this->isDelivery() ? [
                'location' => ['lat' => $this->delivery_lat, 'lng' => $this->delivery_lng],
                'address' => $this->delivery_address,
                'distance_km' => $this->distance_km,
                'code' => $this->when($this->forCustomer, fn () => DeliveryCode::requiredFor($this->resource) ? $this->delivery_otp : null),
            ] : null,
            'drive_thru' => $this->type === OrderType::DriveThru ? $this->driveThru() : null,
            'timing' => [
                'placed_at' => $this->created_at->toIso8601ZuluString(),
                'accepted_at' => $this->accepted_at?->toIso8601ZuluString(),
                'ready_at' => $this->ready_at?->toIso8601ZuluString(),
                'promised_at' => $this->promised_at?->toIso8601ZuluString(),
                'delivered_at' => $this->delivered_at?->toIso8601ZuluString(),
                'predicted_prep_min' => $this->predicted_prep_min,
                'eta_min' => $this->quoted_eta_min,
            ],
            'customer' => $this->customerForStaff(),
            // Who brings the order while it is on its way: a short card for the
            // customer, the full name and phone for the branch.
            'driver' => $this->forCustomer ? DriverCard::for($this->resource) : DriverCard::forStaff($this->resource),
            'elapsed' => $this->elapsed(),
            'notes' => $this->notes,
            'cancel_reason' => $this->cancel_reason,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (OrderItem $item) => [
                'product_id' => $item->product_id,
                'name' => $item->localized('name'),
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price + $item->options_total,
                'line_total' => $item->line_total,
                'notes' => $item->notes,
                'options' => $item->options->map(fn (OrderItemOption $o) => [
                    'group' => $o->localized('group_name'),
                    'name' => $o->localized('name'),
                    'price_delta' => $o->price_delta,
                ])->values(),
            ])->values()),
            'timeline' => $this->whenLoaded('events', fn () => $this->events
                ->where('type', 'status')
                ->map(fn (OrderEvent $e) => [
                    'status' => $e->to_status,
                    'label' => $this->resource->statusLabel($e->to_status),
                    'at' => $e->created_at->toIso8601ZuluString(),
                ])->values()),
            ...($this->forCustomer ? $this->customerExtras() : []),
        ];
    }

    /**
     * @return array{tracking_url: string|null, can_rate: bool, rating: array<string, mixed>|null, points_redeemed: int, points_earned: int}
     */
    private function customerExtras(): array
    {
        $order = $this->resource;
        $rating = $order->relationLoaded('rating') ? $order->rating : $order->rating()->first();

        $earned = $order->relationLoaded('loyaltyEntries')
            ? (int) $order->loyaltyEntries->filter(fn (LoyaltyEntry $e) => $e->type === LedgerType::Earn)->sum('points')
            : (int) $order->loyaltyEntries()->where('type', LedgerType::Earn)->sum('points');

        return [
            'tracking_url' => $order->trackingUrl(),
            'can_rate' => Ratings::canRate($order, null, $rating !== null),
            'rating' => $rating?->present(),
            'points_redeemed' => $order->points_redeemed,
            'points_earned' => $earned,
        ];
    }

    /**
     * Who ordered, for the kitchen: first name, last digits of the phone and
     * how many orders they have placed. Never sent to customers. Needs the
     * `customer.user` relation loaded.
     *
     * @return array{name: string, phone_last4: string|null, orders_count: int}|null
     */
    private function customerForStaff(): ?array
    {
        if ($this->forCustomer || ! $this->resource->relationLoaded('customer')) {
            return null;
        }

        $customer = $this->customer;
        if (! $customer->relationLoaded('user')) {
            return null;
        }

        $phone = preg_replace('/\D/', '', (string) $customer->user->phone) ?? '';

        return [
            'name' => (string) strtok(trim($customer->user->name).' ', ' '),
            'phone_last4' => $phone === '' ? null : substr($phone, -4),
            'orders_count' => $customer->orders_count,
        ];
    }

    /**
     * Seconds since the order was placed (frozen once it is finished) and how
     * far it is past its predicted ready time (frozen once it is ready).
     *
     * @return array{since_placed_sec: int, late_by_sec: int}
     */
    private function elapsed(): array
    {
        $now = CarbonImmutable::now();
        $end = $this->status->isFinal() ? ($this->delivered_at ?? $this->cancelled_at ?? $this->updated_at) : $now;
        $readyBy = $this->ready_actual_at ?? ($this->status->isFinal() ? $end : $now);

        return [
            'since_placed_sec' => (int) max(0, $this->created_at->diffInSeconds($end, false)),
            'late_by_sec' => $this->ready_at === null ? 0 : (int) max(0, $this->ready_at->diffInSeconds($readyBy, false)),
        ];
    }

    public function forCustomer(): self
    {
        $this->forCustomer = true;

        return $this;
    }

    /**
     * The car, the lane and the customer's check-ins; the branch's lanes so
     * the app can ask which one they pulled into.
     *
     * @return array<string, mixed>
     */
    private function driveThru(): array
    {
        $lanes = $this->relationLoaded('branch') ? $this->branch->laneNames() : [];

        return [
            'vehicle' => $this->vehicle,
            // "Start when I set off": held = the kitchen is still waiting for them.
            'start_on_way' => (bool) $this->start_on_way,
            'held' => $this->resource->isHeldForCustomer(),
            // "At a time I choose": the pickup time, when the kitchen starts
            // (once accepted) and whether it is still waiting to.
            'pickup_at' => $this->pickup_at?->toIso8601ZuluString(),
            'kitchen_start_at' => $this->kitchen_start_at?->toIso8601ZuluString(),
            'scheduled' => $this->resource->isWaitingForPickupTime(),
            'lane' => $this->lane,
            'lane_name' => $this->lane !== null ? ($lanes[$this->lane - 1] ?? __('orders.drive_thru.lane', ['number' => $this->lane])) : null,
            'lanes' => $lanes,
            'on_the_way_at' => $this->customer_on_way_at?->toIso8601ZuluString(),
            'arrived_at' => $this->customer_arrived_at?->toIso8601ZuluString(),
            // From the customer's shared location, while it is fresh.
            'distance_m' => $this->customer_located_at?->greaterThan(now()->subSeconds(CheckIns::FRESH_SECONDS))
                ? $this->customer_distance_m : null,
            'located_at' => $this->customer_located_at?->toIso8601ZuluString(),
            'approach_m' => $this->relationLoaded('branch') ? $this->branch->drive_thru_approach_m : null,
            'arrival_m' => $this->relationLoaded('branch') ? $this->branch->drive_thru_arrival_m : null,
        ];
    }
}

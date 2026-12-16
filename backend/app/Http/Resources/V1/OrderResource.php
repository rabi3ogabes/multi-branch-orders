<?php

namespace App\Http\Resources\V1;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderItemOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One order as the customer or the branch sees it. The delivery code (the
 * customer reads it to the driver) is shown to the customer only.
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
            'status_label' => $this->status->label(),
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
                'code' => $this->when($this->forCustomer, $this->delivery_otp),
            ] : null,
            'timing' => [
                'placed_at' => $this->created_at->toIso8601ZuluString(),
                'accepted_at' => $this->accepted_at?->toIso8601ZuluString(),
                'ready_at' => $this->ready_at?->toIso8601ZuluString(),
                'promised_at' => $this->promised_at?->toIso8601ZuluString(),
                'delivered_at' => $this->delivered_at?->toIso8601ZuluString(),
                'predicted_prep_min' => $this->predicted_prep_min,
                'eta_min' => $this->quoted_eta_min,
            ],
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
                    'label' => __('orders.status.'.$e->to_status),
                    'at' => $e->created_at->toIso8601ZuluString(),
                ])->values()),
        ];
    }

    public function forCustomer(): self
    {
        $this->forCustomer = true;

        return $this;
    }
}

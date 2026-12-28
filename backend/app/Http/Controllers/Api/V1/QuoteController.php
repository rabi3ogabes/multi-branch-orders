<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Orders\Checkout;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Payments\Payments;
use App\Domain\Orders\Pricing\PricedLine;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\QuoteRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Which branch, what it costs, when it arrives. Called on every cart change
 * and before checkout; works signed out (signed in, the customer's usual
 * branch gets a small preference and personal vouchers apply).
 * `coupon`: {code, type} of the applied code, or null.
 * `free_delivery`: 'coupon' | 'perk' | null, why delivery_fee is zero (see Checkout).
 * `payment_methods`: what checkout may offer; card only once a gateway is set up.
 */
class QuoteController extends Controller
{
    public function __invoke(QuoteRequest $request, Checkout $checkout, Payments $payments): JsonResponse
    {
        $user = $request->user('sanctum');
        ['quote' => $quote, 'discount' => $discount, 'coupon' => $coupon, 'free_delivery' => $freeDelivery, 'loyalty' => $loyalty] = $checkout->quote($request->validated(), $user instanceof User ? $user : null);

        $branch = $quote->branch;
        $now = CarbonImmutable::now();

        return response()->json(['data' => [
            'branch' => [
                'id' => $branch->id,
                'name' => $branch->localized('name'),
                'status' => $branch->effectiveStatus($now)->value,
            ],
            'type' => $quote->type->value,
            'distance_km' => $quote->distanceKm,
            'items' => array_map(fn (PricedLine $l) => [
                'product_id' => $l->line->product->id,
                'name' => $l->line->product->localized('name'),
                'quantity' => $l->line->quantity,
                'unit_price' => $l->unitPrice + $l->optionsTotal,
                'line_total' => $l->lineTotal(),
            ], $quote->cart->lines),
            'money' => [
                'currency' => config('platform.currency'),
                'subtotal' => $quote->subtotal(),
                'delivery_fee' => $quote->deliveryFee,
                'discount' => $discount,
                'total' => $quote->subtotal() + $quote->deliveryFee - $discount,
            ],
            'coupon' => $coupon === null ? null : ['code' => $coupon->code, 'type' => $coupon->type->value],
            'free_delivery' => $freeDelivery,
            'payment_methods' => array_map(fn (PaymentMethod $method) => $method->value, $payments->offered()),
            'loyalty' => $loyalty->toArray(),
            'prep_minutes' => $quote->prepMinutes,
            'eta_minutes' => $quote->etaMinutes,
            'eta_at' => $now->addMinutes($quote->etaMinutes)->toIso8601ZuluString(),
        ]]);
    }
}

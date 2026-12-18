<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Marketing\Models\Coupon;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * GET /offers: the coupons HQ chose to show on the store's home, each with
 * its code, what it takes off and its brand. Only public codes: never a
 * customer's own, an exhausted one or one outside its dates.
 */
class OfferController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $offers = Coupon::onStore()->get();

        return response()->json(['data' => $offers->map(fn (Coupon $c) => [
            'code' => $c->code,
            'headline' => $c->localized('headline'),
            'type' => $c->type->value,
            'value' => $c->type->usesValue() ? $c->value : null,
            'max_discount' => $c->max_discount,
            'min_subtotal' => $c->min_subtotal,
            'first_order_only' => $c->first_order_only,
            'expires_at' => $c->expires_at?->toIso8601String(),
            'brand' => $c->brand === null ? null : [
                'id' => $c->brand->id,
                'slug' => $c->brand->slug,
                'name' => $c->brand->localized('name'),
                'colors' => $c->brand->colors ?? (object) [],
            ],
        ])->values()]);
    }
}

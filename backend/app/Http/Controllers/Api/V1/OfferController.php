<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Marketing\Models\Coupon;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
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
        $now = CarbonImmutable::now();

        $offers = Coupon::query()
            ->with('brand')
            ->where('is_featured', true)
            ->where('is_active', true)
            ->whereNull('customer_id')
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->where(fn (Builder $q) => $q->whereNull('max_uses')->orWhereColumn('uses', '<', 'max_uses'))
            ->where(fn (Builder $q) => $q->whereNull('brand_id')->orWhereHas('brand', fn (Builder $b) => $b->where('is_active', true)))
            ->orderByRaw('expires_at is null')
            ->orderBy('expires_at')
            ->orderBy('id')
            ->limit(12)
            ->get();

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

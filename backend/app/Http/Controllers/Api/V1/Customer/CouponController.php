<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Models\Coupon;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /me/coupons: the customer's own vouchers that still work (the
 * birthday treat, an apology, a campaign reward…), soonest to end first,
 * each with why it was given, what it takes off and its brand when it is
 * limited to one.
 */
class CouponController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $customer = Customer::for($user);
        $now = CarbonImmutable::now();

        $coupons = Coupon::query()
            ->with('brand')
            ->where('customer_id', $customer->id)
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->where(fn (Builder $q) => $q->whereNull('max_uses')->orWhereColumn('uses', '<', 'max_uses'))
            ->whereDoesntHave('redemptions', fn (Builder $q) => $q->where('customer_id', $customer->id))
            ->orderByRaw('expires_at is null')
            ->orderBy('expires_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return response()->json(['data' => $coupons->map(fn (Coupon $c) => [
            'code' => $c->code,
            'reason' => $c->reason,
            'title' => self::title($c->reason),
            'type' => $c->type->value,
            'value' => $c->type->usesValue() ? $c->value : null,
            'max_discount' => $c->max_discount,
            'min_subtotal' => $c->min_subtotal,
            'expires_at' => $c->expires_at?->toIso8601String(),
            'brand' => $c->brand === null ? null : [
                'id' => $c->brand->id,
                'slug' => $c->brand->slug,
                'name' => $c->brand->localized('name'),
            ],
        ])->values()]);
    }

    private static function title(string $reason): string
    {
        $key = 'customer.coupons.reasons.'.$reason;

        return trans()->has($key) ? __($key) : __('customer.coupons.reasons.default');
    }
}

<?php

namespace App\Domain\Marketing;

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Models\CouponRedemption;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Routing\RoutingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checking, redeeming and issuing discount codes.
 */
final class Coupons
{
    /**
     * The coupon behind a code, if this customer may use it on this order.
     *
     * @throws ValidationException
     */
    public function check(string $code, int $companyId, int $brandId, ?Customer $customer, int $subtotal, ?CarbonImmutable $now = null): Coupon
    {
        $now ??= CarbonImmutable::now();
        $fail = fn (string $key, array $replace = []) => ValidationException::withMessages(['coupon_code' => __('orders.coupon.'.$key, $replace)]);

        $coupon = Coupon::query()
            ->where('code', Str::upper(trim($code)))
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->first();

        if ($coupon === null || ($coupon->customer_id !== null && $coupon->customer_id !== $customer?->id)) {
            throw $fail('invalid');
        }
        if ($coupon->brand_id !== null && $coupon->brand_id !== $brandId) {
            throw $fail('wrong_brand');
        }
        if ($coupon->starts_at !== null && $coupon->starts_at->greaterThan($now)) {
            throw $fail('not_started');
        }
        if ($coupon->expires_at !== null && $coupon->expires_at->lessThanOrEqualTo($now)) {
            throw $fail('expired');
        }
        if ($coupon->max_uses !== null && $coupon->uses >= $coupon->max_uses) {
            throw $fail('used_up');
        }
        if ($customer !== null && $coupon->redemptions()->where('customer_id', $customer->id)->count() >= $coupon->max_uses_per_customer) {
            throw $fail('already_used');
        }
        if ($subtotal < $coupon->min_subtotal) {
            throw $fail('min_subtotal', ['amount' => RoutingService::money($coupon->min_subtotal - $subtotal)]);
        }

        return $coupon;
    }

    /**
     * Count the use. Runs inside the checkout transaction; the guarded
     * increment stops two orders racing for the last use.
     *
     * @throws ValidationException
     */
    public function redeem(Coupon $coupon, Order $order): void
    {
        $taken = Coupon::query()->whereKey($coupon->id)
            ->when($coupon->max_uses !== null, fn ($q) => $q->where('uses', '<', $coupon->max_uses))
            ->increment('uses');

        if ($taken === 0) {
            throw ValidationException::withMessages(['coupon_code' => __('orders.coupon.used_up')]);
        }

        CouponRedemption::query()->create([
            'coupon_id' => $coupon->id,
            'customer_id' => $order->customer_id,
            'order_id' => $order->id,
            'amount' => $order->discount,
        ]);
    }

    /** A cancelled order gives its code back. */
    public function release(Order $order): void
    {
        $redemption = CouponRedemption::query()->where('order_id', $order->id)->first();
        if ($redemption === null) {
            return;
        }

        $redemption->delete();
        Coupon::query()->whereKey($redemption->coupon_id)->where('uses', '>', 0)->decrement('uses');
    }

    /**
     * "Sorry, no branch could take your order": a personal voucher for the
     * same brand.
     */
    public function issueApology(Order $order, int $percent, int $validDays): Coupon
    {
        return Coupon::query()->create([
            'company_id' => $order->company_id,
            'brand_id' => $order->brand_id,
            'customer_id' => $order->customer_id,
            'code' => Coupon::newCode('SORRY'),
            'type' => CouponType::Percent,
            'value' => $percent,
            'max_uses' => 1,
            'max_uses_per_customer' => 1,
            'reason' => 'apology',
            'expires_at' => CarbonImmutable::now()->addDays($validDays)->endOfDay(),
        ]);
    }
}

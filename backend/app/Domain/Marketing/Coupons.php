<?php

namespace App\Domain\Marketing;

use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Models\CouponRedemption;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Routing\Quote;
use App\Domain\Orders\Routing\RoutingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Checking, applying, redeeming and issuing discount codes.
 *
 * A code fails with a 422 on `coupon_code` when it is unknown or someone
 * else's, for another brand or branch, not started or expired, used up (in
 * total or by this customer), first-order-only on a returning customer,
 * below its minimum subtotal, free delivery on a pickup, or when none of the
 * cart's lines qualify (scoped codes, BOGO needs two units).
 */
final class Coupons
{
    /**
     * The coupon behind a code, if this customer may use it on this brand
     * (and branch) and subtotal. Item rules are checked by apply().
     *
     * @throws ValidationException
     */
    public function check(string $code, int $companyId, int $brandId, ?Customer $customer, int $subtotal, ?CarbonImmutable $now = null, ?int $branchId = null): Coupon
    {
        $now ??= CarbonImmutable::now();

        $coupon = Coupon::query()
            ->where('code', Str::upper(trim($code)))
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->first();

        if ($coupon === null || ($coupon->customer_id !== null && $coupon->customer_id !== $customer?->id)) {
            throw self::fail('invalid');
        }
        if ($coupon->brand_id !== null && $coupon->brand_id !== $brandId) {
            throw self::fail('wrong_brand');
        }
        if ($coupon->branch_id !== null && $branchId !== null && $coupon->branch_id !== $branchId) {
            throw self::fail('wrong_branch');
        }
        if ($coupon->starts_at !== null && $coupon->starts_at->greaterThan($now)) {
            throw self::fail('not_started');
        }
        if ($coupon->expires_at !== null && $coupon->expires_at->lessThanOrEqualTo($now)) {
            throw self::fail('expired');
        }
        if ($coupon->max_uses !== null && $coupon->uses >= $coupon->max_uses) {
            throw self::fail('used_up');
        }
        if ($customer !== null && $coupon->redemptions()->where('customer_id', $customer->id)->count() >= $coupon->max_uses_per_customer) {
            throw self::fail('already_used');
        }
        if ($coupon->first_order_only) {
            if ($customer === null) {
                throw self::fail('sign_in');
            }
            if (self::hasOrdered($customer)) {
                throw self::fail('first_order_only');
            }
        }
        if ($subtotal < $coupon->min_subtotal) {
            throw self::fail('min_subtotal', ['amount' => RoutingService::money($coupon->min_subtotal - $subtotal)]);
        }

        return $coupon;
    }

    /**
     * Check a code against a full quote and work out what it takes off.
     *
     * @throws ValidationException
     */
    public function apply(string $code, Quote $quote, ?Customer $customer, ?CarbonImmutable $now = null): AppliedCoupon
    {
        $coupon = $this->check($code, $quote->branch->company_id, $quote->branch->brand_id, $customer, $quote->subtotal(), $now, $quote->branch->id);
        $lines = $quote->cart->lines;

        if ($coupon->type === CouponType::FreeDelivery) {
            if ($quote->type !== OrderType::Delivery) {
                throw self::fail('delivery_only');
            }
            if ($coupon->isScopedToItems() && $coupon->qualifyingLines($lines) === []) {
                throw self::fail('no_items');
            }
            $waived = $coupon->max_discount === null ? $quote->deliveryFee : min($quote->deliveryFee, $coupon->max_discount);

            return new AppliedCoupon($coupon, 0, max(0, $waived));
        }

        $qualifying = $coupon->qualifyingLines($lines);
        if ($qualifying === []) {
            throw self::fail('no_items');
        }
        if ($coupon->type === CouponType::Bogo && Coupon::units($qualifying) < 2) {
            throw self::fail('bogo_needs_two');
        }

        return new AppliedCoupon($coupon, $coupon->discountForLines($lines), 0);
    }

    /**
     * Count the use. Runs inside the checkout transaction; the guarded
     * increment stops two orders racing for the last use. `$amount` is what
     * the code saved (the waived fee for free delivery); the order's coupon
     * discount when omitted.
     *
     * @throws ValidationException
     */
    public function redeem(Coupon $coupon, Order $order, ?int $amount = null): void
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
            'amount' => $amount ?? $order->discount,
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

    /**
     * A personal, single-use voucher from a campaign reward: readable code
     * (the reason as prefix, e.g. WINBACK-7KQ2MX), valid until the end of the
     * day `validDays` from now, optionally limited to a brand and a branch.
     *
     * The company is the brand's, else the customer's own, else that of
     * their latest order.
     *
     * @throws InvalidArgumentException when no company can be found or the type is unknown
     */
    public function issuePersonal(Customer $customer, CouponSpec $spec, string $reason, ?int $brandId = null, ?int $branchId = null): Coupon
    {
        $type = CouponType::tryFrom($spec->type) ?? throw new InvalidArgumentException("Unknown coupon type [{$spec->type}].");

        $companyId = $brandId !== null
            ? Brand::withoutGlobalScopes()->whereKey($brandId)->value('company_id')
            : $customer->homeCompanyId();
        if ($companyId === null) {
            throw new InvalidArgumentException("No company for customer {$customer->id}.");
        }

        $reason = Str::of($reason)->lower()->replaceMatches('/[^a-z0-9_]/', '_')->substr(0, 30)->value() ?: 'campaign';

        return Coupon::query()->create([
            'company_id' => (int) $companyId,
            'brand_id' => $brandId,
            'branch_id' => $branchId,
            'customer_id' => $customer->id,
            'code' => Coupon::newCode(str_replace('_', '', $reason)),
            'type' => $type,
            'value' => $type->usesValue() ? max(0, $spec->value) : 0,
            'max_discount' => $spec->maxDiscount,
            'min_subtotal' => max(0, $spec->minSubtotal),
            'max_uses' => 1,
            'max_uses_per_customer' => 1,
            'reason' => $reason,
            'expires_at' => CarbonImmutable::now()->addDays(max(0, $spec->validDays))->endOfDay(),
        ])->refresh();
    }

    /** Has the customer ever placed an order that went through (not cancelled or rejected)? */
    public static function hasOrdered(Customer $customer): bool
    {
        return Order::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->whereNotIn('status', [OrderStatus::Rejected, OrderStatus::CancelledByCustomer, OrderStatus::CancelledByBranch])
            ->exists();
    }

    /** @param array<string, string> $replace */
    private static function fail(string $key, array $replace = []): ValidationException
    {
        return ValidationException::withMessages(['coupon_code' => __('orders.coupon.'.$key, $replace)]);
    }
}

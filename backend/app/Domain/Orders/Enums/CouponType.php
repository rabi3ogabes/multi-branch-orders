<?php

namespace App\Domain\Orders\Enums;

/**
 * What a coupon takes off.
 *
 * - percent: `value`% of the qualifying lines (capped by max_discount).
 * - fixed: `value` minor units off the qualifying lines, never more than they cost.
 * - free_delivery: the delivery fee is waived (up to max_discount when set);
 *   delivery orders only.
 * - bogo ("buy one, get one free"): when the qualifying lines hold at least two
 *   units, the cheapest qualifying unit (its price with options) is free, once
 *   per order (capped by max_discount). `value` is ignored.
 *
 * "Qualifying lines" are the cart lines inside the coupon's product/category
 * scope, or every line when it has none.
 */
enum CouponType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';
    case FreeDelivery = 'free_delivery';
    case Bogo = 'bogo';

    public function label(?string $locale = null): string
    {
        return __('loyalty.coupon_types.'.$this->value, [], $locale);
    }

    /** Types whose `value` means something. */
    public function usesValue(): bool
    {
        return $this === self::Percent || $this === self::Fixed;
    }
}

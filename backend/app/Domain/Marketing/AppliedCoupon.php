<?php

namespace App\Domain\Marketing;

use App\Domain\Marketing\Models\Coupon;

/**
 * A coupon as it applies to one quote: what it takes off the food
 * (`discount`) and off the delivery fee (`waivedFee`, free-delivery coupons).
 */
final readonly class AppliedCoupon
{
    public function __construct(
        public Coupon $coupon,
        public int $discount,
        public int $waivedFee,
    ) {}

    /** What the coupon saved the customer, for the redemption record. */
    public function saving(): int
    {
        return $this->discount + $this->waivedFee;
    }
}

<?php

namespace App\Domain\Marketing\Broadcasts;

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Models\Coupon;

/**
 * Mints the personal coupon a broadcast variant promises.
 */
interface RewardIssuer
{
    public function issue(Customer $customer, CouponSpec $spec, string $reason, ?int $brandId): Coupon;
}

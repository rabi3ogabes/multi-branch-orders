<?php

namespace App\Domain\Marketing\Broadcasts;

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Coupons;
use App\Domain\Marketing\Models\Coupon;

/** Personal coupons through the coupons service, like every other campaign reward. */
final class CouponsRewardIssuer implements RewardIssuer
{
    public function __construct(private readonly Coupons $coupons) {}

    public function issue(Customer $customer, CouponSpec $spec, string $reason, ?int $brandId): Coupon
    {
        return $this->coupons->issuePersonal($customer, $spec, $reason, $brandId);
    }
}

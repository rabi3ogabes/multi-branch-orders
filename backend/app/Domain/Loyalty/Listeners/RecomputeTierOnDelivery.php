<?php

namespace App\Domain\Loyalty\Listeners;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\LoyaltyTiers;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;

/**
 * A delivery (or a refund) changes the last 12 months' spend: work the
 * customer's tier out again. The points for the order itself were earned
 * at the tier the customer held when it was delivered.
 */
final class RecomputeTierOnDelivery
{
    public function __construct(private readonly LoyaltyTiers $tiers) {}

    public function handle(OrderStatusChanged $event): void
    {
        if ($event->to !== OrderStatus::Delivered && $event->to !== OrderStatus::Refunded) {
            return;
        }

        $customer = Customer::query()->find($event->order->customer_id);
        if ($customer !== null) {
            $this->tiers->recompute($customer);
        }
    }
}

<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Branches\Models\Branch;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;

/**
 * A customer's local time zone, for "on their birthday at 10:00": the time
 * zone of the branch that served their latest order, else of their
 * company's first branch, else the app's.
 */
final class CustomerClock
{
    /** @var array<int, string> */
    private array $companyZones = [];

    public function timezone(Customer $customer): string
    {
        $branchId = Order::withoutGlobalScopes()->where('customer_id', $customer->id)->latest('id')->value('branch_id');
        if ($branchId !== null) {
            $zone = Branch::withoutGlobalScopes()->whereKey($branchId)->value('timezone');
            if (is_string($zone) && $zone !== '') {
                return $zone;
            }
        }

        $companyId = $customer->homeCompanyId();
        if ($companyId !== null) {
            $this->companyZones[$companyId] ??= (string) (Branch::withoutGlobalScopes()->where('company_id', $companyId)->orderBy('id')->value('timezone') ?: config('app.timezone'));

            return $this->companyZones[$companyId];
        }

        return (string) config('app.timezone');
    }
}

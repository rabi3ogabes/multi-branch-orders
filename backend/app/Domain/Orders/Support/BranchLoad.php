<?php

namespace App\Domain\Orders\Support;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;

/**
 * How full a branch's kitchen is: orders waiting for acceptance, accepted
 * or being prepared, against the branch's `max_parallel_orders`.
 */
final class BranchLoad
{
    public function count(Branch $branch): int
    {
        return Order::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->whereIn('status', OrderStatus::kitchenLoad())
            ->count();
    }

    /** 0.0 = idle, 1.0 = at capacity, above 1 = overloaded. */
    public function ratio(Branch $branch): float
    {
        return $this->count($branch) / max(1, $branch->max_parallel_orders);
    }

    /** Orders cooking right now (accepted or preparing). */
    public function inKitchen(Branch $branch): int
    {
        return Order::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->whereIn('status', [OrderStatus::Accepted, OrderStatus::Preparing])
            ->count();
    }
}

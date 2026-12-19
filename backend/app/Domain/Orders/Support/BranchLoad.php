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

    /**
     * Kitchen load of several branches in one grouped query (food court,
     * storefront): branch id → orders waiting or cooking (`load`, as
     * count()) and orders cooking (`cooking`, as inKitchen()).
     *
     * @param  array<int, int>  $branchIds
     * @return array<int, array{load: int, cooking: int}>
     */
    public function counts(array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        $counts = [];
        foreach ($branchIds as $id) {
            $counts[$id] = ['load' => 0, 'cooking' => 0];
        }
        $cooking = [OrderStatus::Accepted->value, OrderStatus::Preparing->value];
        Order::withoutGlobalScopes()
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', OrderStatus::kitchenLoad())
            ->notHeld()
            ->groupBy('branch_id', 'status')
            ->selectRaw('branch_id, status, COUNT(*) AS kitchen_orders')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$counts, $cooking) {
                $id = (int) $row->branch_id;
                $orders = (int) $row->kitchen_orders;
                $counts[$id] = [
                    'load' => ($counts[$id]['load'] ?? 0) + $orders,
                    'cooking' => ($counts[$id]['cooking'] ?? 0) + (in_array((string) $row->status, $cooking, true) ? $orders : 0),
                ];
            });

        return $counts;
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
            ->notHeld()
            ->count();
    }
}

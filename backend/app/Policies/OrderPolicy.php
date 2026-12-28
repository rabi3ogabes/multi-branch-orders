<?php

namespace App\Policies;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use App\Policies\Concerns\AuthorizesTenant;

class OrderPolicy
{
    use AuthorizesTenant;

    /** The customer who placed it, the branch's staff, or its driver. */
    public function view(User $user, Order $order): bool
    {
        return $this->isOwner($user, $order)
            || $order->driver_id === $user->id
            || $this->operate($user, $order);
    }

    /** Only the customer, and only until the branch accepts (the state machine decides). */
    public function cancel(User $user, Order $order): bool
    {
        return $this->isOwner($user, $order);
    }

    /** Drive-thru "on my way" and "I'm here": only the customer who placed it. */
    public function checkIn(User $user, Order $order): bool
    {
        return $this->isOwner($user, $order);
    }

    /** Rate it or order it again: only the customer who placed it. */
    public function rate(User $user, Order $order): bool
    {
        return $this->isOwner($user, $order);
    }

    public function reorder(User $user, Order $order): bool
    {
        return $this->isOwner($user, $order);
    }

    /** Accept, reject, preparing, ready: staff of the order's branch. */
    public function operate(User $user, Order $order): bool
    {
        $branch = Branch::withoutGlobalScopes()->find($order->branch_id);

        return $branch !== null
            && $this->tenant()->canAccessBranch($branch->id)
            && $this->worksAtBranch($user, $branch->id, $branch->brand_id);
    }

    /** Set the status by hand: HQ, the brand's managers and the branch's managers; never branch staff. */
    public function setStatus(User $user, Order $order): bool
    {
        $branch = Branch::withoutGlobalScopes()->find($order->branch_id);

        return $branch !== null
            && $this->tenant()->canAccessBranch($branch->id)
            && $this->managesBranch($user, $branch->id, $branch->brand_id);
    }

    private function isOwner(User $user, Order $order): bool
    {
        return $order->customer()->where('user_id', $user->id)->exists();
    }
}

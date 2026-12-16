<?php

namespace App\Domain\Orders\Listeners;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Support\OverloadGuard;

/**
 * Kitchen load changed (an order entered or left it): go busy, pause, or
 * recover as needed.
 */
final class ReevaluateBranchLoad
{
    public function __construct(private readonly OverloadGuard $guard) {}

    public function handle(OrderStatusChanged $event): void
    {
        $load = OrderStatus::kitchenLoad();
        $entered = in_array($event->to, $load, true);
        $left = $event->from !== null && in_array($event->from, $load, true);

        if ($entered === $left) {
            return;
        }

        $branch = Branch::withoutGlobalScopes()->find($event->order->branch_id);
        if ($branch !== null) {
            $this->guard->evaluate($branch);
        }
    }
}

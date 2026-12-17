<?php

namespace App\Domain\Notifications\Managers;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ManagerAlerts raised an order alert (unaccepted, sla_breach, low_rating)
 * for a branch, whether or not a manager could be reached. The control
 * tower records it in its alerts feed.
 */
final class ManagerAlertRaised
{
    use Dispatchable;

    /**
     * @param  array<string, string|int>  $extra  the alert's extra placeholders (low_rating: stars, comment)
     */
    public function __construct(
        public readonly Order $order,
        public readonly Branch $branch,
        public readonly string $kind,
        public readonly int $minutes,
        public readonly array $extra = [],
        public readonly int $reached = 0,
    ) {}
}

<?php

namespace App\Domain\Branches\Enums;

enum BranchStatus: string
{
    /** Taking orders normally. */
    case Open = 'open';
    /** Taking orders with extra minutes added to every ETA. */
    case Busy = 'busy';
    /** Temporarily not taking orders (until `paused_until`). */
    case Paused = 'paused';
    /** Closed until a manager reopens it, or until `paused_until` when set ("closed for today"). */
    case Closed = 'closed';

    public function acceptsOrders(): bool
    {
        return $this === self::Open || $this === self::Busy;
    }
}

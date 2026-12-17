<?php

namespace App\Domain\Dispatch\Enums;

/**
 * pending → offering → assigned → at_branch → picked_up → completed
 * An offering trip whose offer is declined or expires goes back to pending;
 * a reassigned trip goes back to pending. Any trip that loses all its orders
 * before pickup is cancelled.
 */
enum TripStatus: string
{
    case Pending = 'pending';
    case Offering = 'offering';
    case Assigned = 'assigned';
    case AtBranch = 'at_branch';
    case PickedUp = 'picked_up';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** Still waiting for a driver. */
    public function isUnassigned(): bool
    {
        return in_array($this, [self::Pending, self::Offering], true);
    }

    /** A driver has it and it isn't finished. */
    public function isActive(): bool
    {
        return in_array($this, [self::Assigned, self::AtBranch, self::PickedUp], true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled], true);
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Pending, self::Offering, self::Assigned, self::AtBranch, self::PickedUp];
    }

    /**
     * @return list<self>
     */
    public static function driverActive(): array
    {
        return [self::Assigned, self::AtBranch, self::PickedUp];
    }
}

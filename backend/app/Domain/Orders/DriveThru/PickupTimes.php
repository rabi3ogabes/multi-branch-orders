<?php

namespace App\Domain\Orders\DriveThru;

use App\Domain\Branches\Models\Branch;
use Carbon\CarbonImmutable;

/**
 * Drive-thru "at a time I choose": the pickup times a branch offers. Every
 * quarter hour from EARLIEST_MINUTES ahead to the end of tomorrow (the
 * branch's own days), while the branch is open. The order is accepted as
 * usual; the kitchen starts it at the pickup time less its prep time.
 */
final class PickupTimes
{
    public const STEP_MINUTES = 15;

    /** The first pickup time offered, at least this far ahead. */
    public const EARLIEST_MINUTES = 30;

    /**
     * @return list<CarbonImmutable> UTC
     */
    public function for(Branch $branch, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $hours = $branch->hours();
        $earliest = $now->addMinutes(self::EARLIEST_MINUTES)->utc();
        $minute = (int) $earliest->format('i');
        $at = $earliest->startOfMinute()->addMinutes((self::STEP_MINUTES - $minute % self::STEP_MINUTES) % self::STEP_MINUTES);
        if ($at->lessThan($earliest)) {
            $at = $at->addMinutes(self::STEP_MINUTES);
        }
        $last = $this->last($branch, $now);

        $times = [];
        for (; $at->lessThanOrEqualTo($last); $at = $at->addMinutes(self::STEP_MINUTES)) {
            if ($hours->isOpenAt($at)) {
                $times[] = $at;
            }
        }

        return $times;
    }

    /** Whether $at is a pickup time the branch can take now (any minute, not only the offered quarters). */
    public function allows(Branch $branch, CarbonImmutable $at, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $at->greaterThanOrEqualTo($now->addMinutes(self::EARLIEST_MINUTES - 1))
            && $at->lessThanOrEqualTo($this->last($branch, $now))
            && $branch->hours()->isOpenAt($at);
    }

    private function last(Branch $branch, CarbonImmutable $now): CarbonImmutable
    {
        return $now->setTimezone($branch->timezone)->startOfDay()->addDays(2)->subMinute()->utc();
    }
}

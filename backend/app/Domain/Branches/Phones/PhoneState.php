<?php

namespace App\Domain\Branches\Phones;

/**
 * Whether a new order makes a branch's phone ring, best first. A branch is as
 * good as its best phone: one that rings is enough.
 */
enum PhoneState: string
{
    /** Signed up for order alerts and heard from lately. */
    case Ready = 'ready';

    /** Rings, but its app is older than the version alerts are reliable on. */
    case Outdated = 'outdated';

    /** Signed in without order alerts: silent as soon as the app is closed. */
    case AppOnly = 'app_only';

    /** Signed in, but not heard from for a day: off, offline or put away. */
    case Quiet = 'quiet';

    /** No phone is signed in to the branch at all. */
    case None = 'none';

    public function rank(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    public function needsAttention(): bool
    {
        return $this !== self::Ready;
    }

    /** @param list<self> $states */
    public static function best(array $states): self
    {
        usort($states, fn (self $a, self $b): int => $a->rank() <=> $b->rank());

        return $states[0] ?? self::None;
    }
}

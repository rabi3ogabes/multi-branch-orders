<?php

namespace App\Domain\Dispatch;

/** How recently a driver must have been seen to count as live. */
final class LocatorWindow
{
    public static function seconds(): int
    {
        return (int) config('platform.dispatch.seen_within_seconds', 90);
    }
}

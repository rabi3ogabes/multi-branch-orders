<?php

namespace App\Domain\Ops;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The scheduler's pulse: `ops:heartbeat` runs every minute and stamps the
 * time in the cache. A missing or old stamp means cron stopped calling
 * `schedule:run` (or the scheduler crashes before reaching it).
 */
final class Heartbeat
{
    public const KEY = 'ops:scheduler:heartbeat';

    public function __construct(private readonly Cache $cache) {}

    public function beat(?CarbonImmutable $now = null): void
    {
        $this->cache->forever(self::KEY, ($now ?? CarbonImmutable::now())->getTimestamp());
    }

    public function last(): ?CarbonImmutable
    {
        $stamp = $this->cache->get(self::KEY);

        return is_numeric($stamp) ? CarbonImmutable::createFromTimestamp((int) $stamp) : null;
    }

    /** Whole minutes since the last beat, or null when there never was one. */
    public function ageMinutes(?CarbonImmutable $now = null): ?int
    {
        $last = $this->last();

        return $last === null ? null : (int) floor($last->diffInSeconds($now ?? CarbonImmutable::now()) / 60);
    }

    public function isStale(?CarbonImmutable $now = null): bool
    {
        $age = $this->ageMinutes($now);

        return $age === null || $age >= OpsSettings::heartbeatStaleMinutes();
    }
}

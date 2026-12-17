<?php

namespace App\Domain\Ops;

/**
 * Platform-wide reliability thresholds (not per company): the `ops` group of
 * the platform defaults, with safe fallbacks until it is configured.
 */
final class OpsSettings
{
    /** Failed jobs inside the alert window that raise an HQ alert. */
    public static function failedJobsThreshold(): int
    {
        return max(1, (int) config('platform.defaults.ops.failed_jobs_alert_threshold', 10));
    }

    public static function failedJobsWindowMinutes(): int
    {
        return max(1, (int) config('platform.defaults.ops.failed_jobs_window_minutes', 15));
    }

    /** The same ops alert is raised at most once per this many minutes. */
    public static function alertCooldownMinutes(): int
    {
        return max(1, (int) config('platform.defaults.ops.alert_cooldown_minutes', 60));
    }

    /** No scheduler heartbeat for longer than this = stale. */
    public static function heartbeatStaleMinutes(): int
    {
        return max(1, (int) config('platform.defaults.ops.heartbeat_stale_minutes', 5));
    }

    /** The oldest waiting job older than this = queue backlog. */
    public static function queueBacklogSeconds(): int
    {
        return max(1, (int) config('platform.defaults.ops.queue_backlog_seconds', 300));
    }
}

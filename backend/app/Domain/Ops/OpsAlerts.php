<?php

namespace App\Domain\Ops;

use App\Domain\Analytics\ControlTower\AlertFeed;
use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Analytics\ControlTower\Models\ControlTowerAlert;
use App\Domain\Branches\Models\Company;
use App\Domain\Notifications\Managers\BranchManagers;
use App\Domain\Notifications\Managers\ManagerAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Log;

/**
 * Platform trouble raised to every company's HQ: a control tower alert
 * (company-wide, so only HQ sees it) and a notification to the HQ admins
 * through the notification router.
 *
 * - queue_failures: at least ops.failed_jobs_alert_threshold jobs failed in
 *   the last ops.failed_jobs_window_minutes (checked every minute by
 *   ops:watch, which runs on the scheduler).
 * - scheduler_stale: no heartbeat for ops.heartbeat_stale_minutes. The
 *   scheduler cannot report its own death, so this is checked by the health
 *   endpoint (polled by uptime monitors) after it answers. A scheduler that
 *   never beat at all is only reported in production.
 *
 * Each kind fires at most once per ops.alert_cooldown_minutes: a cache gate
 * stops concurrent callers, the feed (per company) survives a cache flush.
 */
final class OpsAlerts
{
    public function __construct(
        private readonly Heartbeat $heartbeat,
        private readonly QueueMonitor $queue,
        private readonly AlertFeed $feed,
        private readonly ManagerAlerts $alerts,
        private readonly BranchManagers $managers,
        private readonly Cache $cache,
    ) {}

    /** @return int companies alerted */
    public function checkFailedJobs(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $window = OpsSettings::failedJobsWindowMinutes();
        $failed = $this->queue->failedSince($now->subMinutes($window));

        if ($failed < OpsSettings::failedJobsThreshold()) {
            return 0;
        }

        return $this->raise(AlertKind::QueueFailures, AlertSeverity::Critical, ['count' => $failed, 'minutes' => $window], $now);
    }

    /** @return int companies alerted */
    public function checkScheduler(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        if (! $this->heartbeat->isStale($now)) {
            return 0;
        }

        $age = $this->heartbeat->ageMinutes($now);
        if ($age === null && ! app()->isProduction()) {
            return 0;
        }

        return $this->raise(AlertKind::SchedulerStale, AlertSeverity::Critical, ['minutes' => $age ?? OpsSettings::heartbeatStaleMinutes()], $now);
    }

    /**
     * @param  array<string, int>  $replace
     */
    private function raise(AlertKind $kind, AlertSeverity $severity, array $replace, CarbonImmutable $now): int
    {
        $cooldown = OpsSettings::alertCooldownMinutes();
        if (! $this->cache->add('ops:alert:'.$kind->value, $now->getTimestamp(), $now->addMinutes($cooldown))) {
            return 0;
        }

        Log::critical('Ops alert: '.$kind->value, $replace);

        $alerted = 0;
        foreach (Company::query()->orderBy('id')->get(['id']) as $company) {
            $recent = ControlTowerAlert::query()
                ->where('company_id', $company->id)
                ->where('kind', $kind->value)
                ->where('created_at', '>=', $now->subMinutes($cooldown))
                ->exists();
            if ($recent) {
                continue;
            }

            $this->feed->record($kind, $severity, companyId: $company->id, replace: $replace, meta: ['ops' => true], now: $now);
            $this->alerts->anomaly($this->managers->hq($company->id), $kind->value, $replace, $company->id);
            $alerted++;
        }

        return $alerted;
    }
}

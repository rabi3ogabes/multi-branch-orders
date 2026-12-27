<?php

namespace App\Providers;

use App\Domain\Ops\Console\OpsDoctor;
use App\Domain\Ops\Console\OpsWatch;
use App\Domain\Shared\Scheduling\InProcess;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Production reliability (Phase 9):
 *
 * - ops:watch every minute: the scheduler heartbeat (read by the health
 *   endpoint) and the failed-jobs alert to HQ.
 * - ops:doctor on demand (after a deploy): misconfiguration report, exit 1
 *   on errors.
 * - Failed jobs (dead letters) are listed in the admin panel (FailedJobs page).
 */
class OpsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([OpsDoctor::class, OpsWatch::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Not onOneServer: every scheduler host proves it is alive.
            InProcess::command($schedule, 'ops:watch')->everyMinute()->withoutOverlapping(5);
        });
    }
}

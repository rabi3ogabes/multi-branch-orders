<?php

namespace App\Providers;

use App\Domain\Analytics\Anomalies\Console\DetectAnomalies;
use App\Domain\Analytics\ControlTower\Listeners\RecordBranchAutoPause;
use App\Domain\Analytics\ControlTower\Listeners\RecordManagerAlert;
use App\Domain\Analytics\ControlTower\Listeners\RecordUnacceptedEscalation;
use App\Domain\Branches\Events\BranchStatusChanged;
use App\Domain\Notifications\Managers\ManagerAlertRaised;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * The HQ control tower: live KPIs, the alerts feed and anomaly detection (Phase 8).
 *
 * - Feed writers: order acceptance escalations (manager level), SLA breach
 *   and low-rating manager alerts, and overload auto-pauses.
 * - analytics:detect-anomalies every 10 minutes (rejection spikes, rating
 *   drops, drivers' repeated delays).
 */
class ControlTowerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(OrderAcceptanceEscalated::class, RecordUnacceptedEscalation::class);
        Event::listen(ManagerAlertRaised::class, RecordManagerAlert::class);
        Event::listen(BranchStatusChanged::class, RecordBranchAutoPause::class);

        if ($this->app->runningInConsole()) {
            $this->commands([DetectAnomalies::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('analytics:detect-anomalies')->everyTenMinutes()->withoutOverlapping()->onOneServer();
        });
    }
}

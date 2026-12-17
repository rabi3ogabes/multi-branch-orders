<?php

namespace App\Providers;

use App\Domain\Analytics\PrepTime\Console\TrainPrepModelsCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Prep-time model v2 (Phase 8): the nightly per-branch retrain.
 *
 * Schedule (UTC): daily 03:45 prep:train (06:45 in Riyadh), after the night's
 * orders are finished and before the day's service starts.
 */
class PrepTimeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([TrainPrepModelsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('prep:train')->dailyAt('03:45')->withoutOverlapping()->onOneServer();
        });
    }
}

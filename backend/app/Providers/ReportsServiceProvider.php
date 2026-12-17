<?php

namespace App\Providers;

use App\Domain\Analytics\Automated\Console\SendAutomatedReportsCommand;
use App\Domain\Analytics\Reports\Support\OrderSource;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Reports, exports and the weekly / monthly automated reports (Phase 8).
 *
 * Schedule (UTC): reports:send every 5 minutes. Local due times are worked
 * out per brand and company inside AutomatedReports (weekly: Monday 08:00
 * brand time; monthly: the 1st at 09:00 company time), and report_runs
 * makes every send happen once. The daily branch summary stays with
 * Phase 6 (notifications:daily-summaries) and links to the reports page.
 */
class ReportsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request or job: it caches branch timezones per filter.
        $this->app->scoped(OrderSource::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SendAutomatedReportsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('reports:send')
                ->everyFiveMinutes()
                ->withoutOverlapping(30)
                ->onOneServer();
        });
    }
}

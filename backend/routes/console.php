<?php

use App\Domain\Branches\Models\Company;
use App\Domain\Dispatch\Dispatcher;
use App\Domain\Marketing\Broadcasts\BroadcastRunner;
use App\Domain\Marketing\Campaigns\CampaignDefaults;
use App\Domain\Marketing\Segments\SegmentBuilder;
use App\Domain\Notifications\Managers\DailySummary;
use App\Domain\Notifications\Managers\LateDeliveryMonitor;
use App\Domain\Notifications\Managers\SlaMonitor;
use App\Domain\Notifications\Managers\WindowWaitMonitor;
use App\Domain\Notifications\Push\DevicePruner;
use App\Domain\Orders\AcceptanceMonitor;
use App\Domain\Orders\DriveThru\KitchenStarts;
use App\Domain\Shared\Scheduling\InProcess;
use Illuminate\Console\Scheduling\Schedule as ConsoleSchedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Automations run by the scheduler (`php artisan schedule:work` locally, one
| cron line `* * * * * php artisan schedule:run` in production).
|
| What runs every minute or more often runs inside the scheduler's own process
| (InProcess): starting PHP for each of these small checks cost the server far
| more than the checks themselves.
|
| The two ten-second checks (orders:watch-acceptance and dispatch:tick) are
| scheduled in AppServiceProvider, ahead of everything else.
*/

$schedule = app(ConsoleSchedule::class);

Artisan::command('orders:watch-acceptance', function (AcceptanceMonitor $monitor) {
    $tally = $monitor->sweep();
    if (array_sum($tally) > 0) {
        $this->info(sprintf('Escalated %d, rerouted %d, cancelled %d.', $tally['escalated'], $tally['rerouted'], $tally['cancelled']));
    }
})->purpose('Escalate, reroute or cancel orders no branch has accepted');

Artisan::command('dispatch:tick', function (Dispatcher $dispatcher) {
    $tally = $dispatcher->sweep();
    if (array_sum($tally) > 0) {
        $this->info(sprintf(
            'Planned %d (new trips %d), offered %d, expired %d, alerted %d, reassigned %d.',
            $tally['planned'], $tally['trips'], $tally['offered'], $tally['expired'], $tally['alerted'], $tally['reassigned'],
        ));
    }
})->purpose('Plan trips, offer them to drivers, alert HQ and reassign stuck trips');

Artisan::command('notifications:watch-sla', function (SlaMonitor $monitor, WindowWaitMonitor $window, LateDeliveryMonitor $road) {
    $alerted = $monitor->sweep();
    if ($alerted > 0) {
        $this->info(sprintf('Alerted managers about %d late order(s).', $alerted));
    }
    $cars = $window->sweep();
    if ($cars > 0) {
        $this->info(sprintf('Alerted managers about %d car(s) waiting at the drive-thru window.', $cars));
    }
    $deliveries = $road->sweep();
    if ($deliveries > 0) {
        $this->info(sprintf('Alerted managers about %d late delivery(ies).', $deliveries));
    }
})->purpose('Alert branch managers about late orders, drive-thru cars kept waiting and late deliveries');

InProcess::command($schedule, 'notifications:watch-sla')->everyMinute()->withoutOverlapping()->onOneServer();

Artisan::command('orders:start-scheduled', function (KitchenStarts $starts) {
    $started = $starts->sweep();
    if ($started > 0) {
        $this->info(sprintf('Told the kitchen to start %d pickup-time order(s).', $started));
    }
})->purpose('Tell branches to start drive-thru orders whose pickup time is near');

InProcess::command($schedule, 'orders:start-scheduled')->everyMinute()->withoutOverlapping()->onOneServer();

Artisan::command('notifications:daily-summaries', function (DailySummary $summary) {
    $sent = $summary->sweep();
    if ($sent > 0) {
        $this->info(sprintf('Sent the daily summary for %d branch(es).', $sent));
    }
})->purpose('Send each branch its daily summary at its local summary time');

InProcess::command($schedule, 'notifications:daily-summaries')->everyMinute()->withoutOverlapping()->onOneServer();

Artisan::command('notifications:prune-devices', function (DevicePruner $pruner) {
    $this->info(sprintf('Forgot %d app install(s) not seen for a while.', $pruner->prune()));
})->purpose('Forget push tokens of app installs not seen for notifications.device_prune_days');

Schedule::command('notifications:prune-devices')->dailyAt('03:15')->onOneServer();

// Privacy: old driver location points and proof-of-delivery photos (see /privacy).
Schedule::command('privacy:prune')->dailyAt('03:25')->withoutOverlapping()->onOneServer();

Artisan::command('marketing:segments', function (SegmentBuilder $segments) {
    $this->info(sprintf('Profiled %d customer(s).', $segments->run()));
})->purpose('Recompute customer RFM scores and segments from delivered orders');

Schedule::command('marketing:segments')->dailyAt('02:30')->withoutOverlapping()->onOneServer();

Artisan::command('marketing:broadcasts', function (BroadcastRunner $runner) {
    $tally = $runner->tick();
    if (array_sum($tally) > 0) {
        $this->info(sprintf('Started %d, sent %d, skipped %d, finished %d.', $tally['started'], $tally['sent'], $tally['skipped'], $tally['finished']));
    }
})->purpose('Send scheduled marketing broadcasts that are due');

InProcess::command($schedule, 'marketing:broadcasts')->everyMinute()->withoutOverlapping()->onOneServer();

Artisan::command('campaigns:install-defaults {--company= : Only this company id}', function (CampaignDefaults $defaults) {
    $companyId = $this->option('company');

    if ($companyId !== null) {
        $company = is_numeric($companyId) ? Company::query()->find((int) $companyId) : null;
        if ($company === null) {
            $this->error('No company with id '.(is_scalar($companyId) ? (string) $companyId : '?').'.');

            return 1;
        }
        $created = $defaults->install($company);
    } else {
        $created = $defaults->installAll();
    }

    $this->info(sprintf('Created %d campaign(s); existing ones were left as they are.', $created));

    return 0;
})->purpose('Create the default automatic campaigns for every company (idempotent)');

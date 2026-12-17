<?php

use App\Domain\Dispatch\Dispatcher;
use App\Domain\Notifications\Managers\DailySummary;
use App\Domain\Notifications\Managers\SlaMonitor;
use App\Domain\Notifications\Push\DevicePruner;
use App\Domain\Orders\AcceptanceMonitor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Automations run by the scheduler (`php artisan schedule:work` locally, one
| cron line `* * * * * php artisan schedule:run` in production).
*/

Artisan::command('orders:watch-acceptance', function (AcceptanceMonitor $monitor) {
    $tally = $monitor->sweep();
    if (array_sum($tally) > 0) {
        $this->info(sprintf('Escalated %d, rerouted %d, cancelled %d.', $tally['escalated'], $tally['rerouted'], $tally['cancelled']));
    }
})->purpose('Escalate, reroute or cancel orders no branch has accepted');

Schedule::command('orders:watch-acceptance')->everyTenSeconds()->withoutOverlapping()->onOneServer();

Artisan::command('dispatch:tick', function (Dispatcher $dispatcher) {
    $tally = $dispatcher->sweep();
    if (array_sum($tally) > 0) {
        $this->info(sprintf(
            'Planned %d (new trips %d), offered %d, expired %d, alerted %d, reassigned %d.',
            $tally['planned'], $tally['trips'], $tally['offered'], $tally['expired'], $tally['alerted'], $tally['reassigned'],
        ));
    }
})->purpose('Plan trips, offer them to drivers, alert HQ and reassign stuck trips');

Schedule::command('dispatch:tick')->everyTenSeconds()->withoutOverlapping()->onOneServer();

Artisan::command('notifications:watch-sla', function (SlaMonitor $monitor) {
    $alerted = $monitor->sweep();
    if ($alerted > 0) {
        $this->info(sprintf('Alerted managers about %d late order(s).', $alerted));
    }
})->purpose('Alert branch managers about orders past their predicted ready time');

Schedule::command('notifications:watch-sla')->everyMinute()->withoutOverlapping()->onOneServer();

Artisan::command('notifications:daily-summaries', function (DailySummary $summary) {
    $sent = $summary->sweep();
    if ($sent > 0) {
        $this->info(sprintf('Sent the daily summary for %d branch(es).', $sent));
    }
})->purpose('Send each branch its daily summary at its local summary time');

Schedule::command('notifications:daily-summaries')->everyMinute()->withoutOverlapping()->onOneServer();

Artisan::command('notifications:prune-devices', function (DevicePruner $pruner) {
    $this->info(sprintf('Forgot %d app install(s) not seen for a while.', $pruner->prune()));
})->purpose('Forget push tokens of app installs not seen for notifications.device_prune_days');

Schedule::command('notifications:prune-devices')->dailyAt('03:15')->onOneServer();

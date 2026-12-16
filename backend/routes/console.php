<?php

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

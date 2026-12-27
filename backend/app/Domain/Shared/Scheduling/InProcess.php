<?php

namespace App\Domain\Shared\Scheduling;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Schedules an artisan command inside the scheduler's own PHP process.
 *
 * `$schedule->command()` starts a new PHP process per run, and booting the
 * application costs far more than the small sweeps we run all day (about
 * 0.4 s of CPU against a few milliseconds). A command that runs every minute
 * or more often belongs here; a long or memory-hungry one (reports, model
 * training) keeps a process of its own.
 */
final class InProcess
{
    public static function command(Schedule $schedule, string $command): CallbackEvent
    {
        return $schedule->call(static function (Application $app) use ($command): void {
            // As between two queue jobs: settings changed since the last run
            // must count, and nothing resolved for one run leaks into the next.
            $app->forgetScopedInstances();

            $exitCode = Artisan::call($command);
            if ($exitCode !== Command::SUCCESS) {
                throw new RuntimeException("{$command} failed with exit code {$exitCode}.");
            }
        })->name($command);
    }
}

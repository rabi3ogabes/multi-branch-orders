<?php

namespace App\Domain\Ops\Console;

use App\Domain\Ops\ConfigDoctor;
use Illuminate\Console\Command;

/**
 * Pre-flight check for a server (run after every deploy). Exit code 1 when
 * any error is found, so a deploy script can stop on it.
 */
final class OpsDoctor extends Command
{
    protected $signature = 'ops:doctor';

    protected $description = 'Report misconfiguration (debug on, test drivers, inline queue, missing keys or mail) before going live';

    public function handle(ConfigDoctor $doctor): int
    {
        $findings = $doctor->diagnose();

        if ($findings === []) {
            $this->info('No problems found ('.app()->environment().').');

            return self::SUCCESS;
        }

        $this->table(['Level', 'Setting', 'Problem'], array_map(
            fn (array $f): array => [strtoupper($f['level']), $f['check'], $f['message']],
            $findings,
        ));

        $errors = count(array_filter($findings, fn (array $f): bool => $f['level'] === ConfigDoctor::ERROR));
        $warnings = count($findings) - $errors;

        if ($errors > 0) {
            $this->error("{$errors} error(s), {$warnings} warning(s).");

            return self::FAILURE;
        }

        $this->warn("{$warnings} warning(s).");

        return self::SUCCESS;
    }
}

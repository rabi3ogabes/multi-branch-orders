<?php

namespace App\Domain\Analytics\Automated\Console;

use App\Domain\Analytics\Automated\AutomatedReports;
use Illuminate\Console\Command;

/** Sends the weekly brand and monthly HQ reports that are due (idempotent). */
final class SendAutomatedReportsCommand extends Command
{
    protected $signature = 'reports:send';

    protected $description = 'Send the weekly brand reports and monthly HQ reports that are due';

    public function handle(AutomatedReports $reports): int
    {
        $sent = $reports->sweep();
        $this->info("Weekly reports sent: {$sent['weekly']}. Monthly reports sent: {$sent['monthly']}.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Domain\Ops\Console;

use App\Domain\Ops\Heartbeat;
use App\Domain\Ops\OpsAlerts;
use Illuminate\Console\Command;

/**
 * Every minute (OpsServiceProvider): stamp the scheduler heartbeat, then
 * raise an HQ alert when too many jobs failed recently.
 */
final class OpsWatch extends Command
{
    protected $signature = 'ops:watch';

    protected $description = 'Record the scheduler heartbeat and alert HQ when queued jobs keep failing';

    public function handle(Heartbeat $heartbeat, OpsAlerts $alerts): int
    {
        $heartbeat->beat();

        $alerted = $alerts->checkFailedJobs();
        if ($alerted > 0) {
            $this->warn("Alerted HQ of {$alerted} company(ies) about failing jobs.");
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Domain\Analytics\Anomalies\Console;

use App\Domain\Analytics\Anomalies\AnomalyDetector;
use Illuminate\Console\Command;

/**
 * Scheduled every 10 minutes by ControlTowerServiceProvider.
 */
final class DetectAnomalies extends Command
{
    protected $signature = 'analytics:detect-anomalies';

    protected $description = 'Look for rejection spikes, rating drops and drivers running late; alert the control tower and the right managers';

    public function handle(AnomalyDetector $detector): int
    {
        $written = $detector->sweep();
        $this->info("Anomaly alerts raised: {$written}");

        return self::SUCCESS;
    }
}

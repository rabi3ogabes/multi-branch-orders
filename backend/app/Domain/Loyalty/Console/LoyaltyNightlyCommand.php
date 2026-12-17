<?php

namespace App\Domain\Loyalty\Console;

use App\Domain\Loyalty\LoyaltyTiers;
use App\Domain\Loyalty\PointsExpiry;
use Illuminate\Console\Command;

/**
 * Nightly loyalty upkeep: expire points past their date (FIFO), then work
 * every active customer's tier out again (tiers follow a rolling 12 months,
 * so they can also go down).
 */
final class LoyaltyNightlyCommand extends Command
{
    protected $signature = 'loyalty:nightly';

    protected $description = 'Expire due loyalty points and recompute tiers';

    public function handle(PointsExpiry $expiry, LoyaltyTiers $tiers): int
    {
        $expired = $expiry->run();
        $changed = $tiers->recomputeAll();
        $this->info("Expired {$expired} points; {$changed} tiers changed.");

        return self::SUCCESS;
    }
}

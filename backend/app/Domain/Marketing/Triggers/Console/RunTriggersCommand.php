<?php

namespace App\Domain\Marketing\Triggers\Console;

use App\Domain\Marketing\Triggers\AbandonedCartTrigger;
use App\Domain\Marketing\Triggers\BirthdayTrigger;
use App\Domain\Marketing\Triggers\CrossBrandTrigger;
use App\Domain\Marketing\Triggers\IdleCapacityTrigger;
use App\Domain\Marketing\Triggers\MomentTrigger;
use App\Domain\Marketing\Triggers\PointsExpiringTrigger;
use App\Domain\Marketing\Triggers\RatingRequestTrigger;
use App\Domain\Marketing\Triggers\Trigger;
use App\Domain\Marketing\Triggers\WelcomeTrigger;
use App\Domain\Marketing\Triggers\WinBackTrigger;
use Illuminate\Console\Command;

/**
 * Run automatic campaign triggers now (the scheduler runs each on its own
 * cadence; this is for ops and debugging): `marketing:triggers` runs all,
 * `marketing:triggers welcome win_back` only those.
 */
final class RunTriggersCommand extends Command
{
    /** @var array<string, class-string<Trigger>> */
    public const TRIGGERS = [
        'welcome' => WelcomeTrigger::class,
        'abandoned_cart' => AbandonedCartTrigger::class,
        'rating_request' => RatingRequestTrigger::class,
        'win_back' => WinBackTrigger::class,
        'birthday' => BirthdayTrigger::class,
        'cross_brand' => CrossBrandTrigger::class,
        'points_expiring' => PointsExpiringTrigger::class,
        'idle_capacity' => IdleCapacityTrigger::class,
        'moment' => MomentTrigger::class,
    ];

    protected $signature = 'marketing:triggers {trigger?* : welcome, abandoned_cart, rating_request, win_back, birthday, cross_brand, points_expiring, idle_capacity, moment}';

    protected $description = 'Run automatic marketing triggers now';

    public function handle(): int
    {
        $names = (array) $this->argument('trigger');
        $names = $names === [] ? array_keys(self::TRIGGERS) : array_map('strval', $names);

        $unknown = array_diff($names, array_keys(self::TRIGGERS));
        if ($unknown !== []) {
            $this->error('Unknown trigger: '.implode(', ', $unknown));

            return self::INVALID;
        }

        foreach ($names as $name) {
            $sent = $this->laravel->make(self::TRIGGERS[$name])->run();
            $this->line(sprintf('%-16s %d sent', $name, $sent));
        }

        return self::SUCCESS;
    }
}

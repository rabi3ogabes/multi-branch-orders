<?php

namespace App\Providers;

use App\Domain\Loyalty\Console\LoyaltyNightlyCommand;
use App\Domain\Loyalty\Listeners\RecomputeTierOnDelivery;
use App\Domain\Marketing\Triggers\AbandonedCartTrigger;
use App\Domain\Marketing\Triggers\BirthdayTrigger;
use App\Domain\Marketing\Triggers\Console\RunTriggersCommand;
use App\Domain\Marketing\Triggers\CrossBrandTrigger;
use App\Domain\Marketing\Triggers\IdleCapacityTrigger;
use App\Domain\Marketing\Triggers\MomentTrigger;
use App\Domain\Marketing\Triggers\PointsExpiringTrigger;
use App\Domain\Marketing\Triggers\RatingRequestTrigger;
use App\Domain\Marketing\Triggers\Trigger;
use App\Domain\Marketing\Triggers\Weather\OpenMeteoWeather;
use App\Domain\Marketing\Triggers\Weather\WeatherProvider;
use App\Domain\Marketing\Triggers\WelcomeTrigger;
use App\Domain\Marketing\Triggers\WinBackTrigger;
use App\Domain\Orders\Events\OrderStatusChanged;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Marketing autopilot (Phase 7): the automatic campaign triggers and their
 * schedule, the weather source for moment campaigns, loyalty tier upkeep,
 * and the customer cart routes (routes/marketing.php, under /api/v1).
 *
 * Schedule (UTC; local times are handled inside each trigger):
 *   every 5 min   abandoned_cart, rating_request, idle_capacity
 *   every 10 min  welcome, moment
 *   every 15 min  birthday (send_at in the customer's local time)
 *   hourly        win_back (:07), cross_brand (:37)
 *   daily 06:10   points_expiring
 *   daily 02:40   loyalty:nightly (points expiry, then tiers)
 */
class MarketingTriggersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WeatherProvider::class, OpenMeteoWeather::class);
    }

    public function boot(): void
    {
        Event::listen(OrderStatusChanged::class, RecomputeTierOnDelivery::class);

        if (! $this->app->routesAreCached()) {
            Route::prefix('api/v1')->name('api.v1.')->middleware('api')->group(base_path('routes/marketing.php'));
        }

        if ($this->app->runningInConsole()) {
            $this->commands([RunTriggersCommand::class, LoyaltyNightlyCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $every = [
                'everyFiveMinutes' => [AbandonedCartTrigger::class, RatingRequestTrigger::class, IdleCapacityTrigger::class],
                'everyTenMinutes' => [WelcomeTrigger::class, MomentTrigger::class],
                'everyFifteenMinutes' => [BirthdayTrigger::class],
            ];
            foreach ($every as $frequency => $triggers) {
                foreach ($triggers as $trigger) {
                    $this->schedule($schedule, $trigger)->{$frequency}();
                }
            }

            $this->schedule($schedule, WinBackTrigger::class)->hourlyAt(7);
            $this->schedule($schedule, CrossBrandTrigger::class)->hourlyAt(37);
            $this->schedule($schedule, PointsExpiringTrigger::class)->dailyAt('06:10');

            $schedule->command('loyalty:nightly')->dailyAt('02:40')->withoutOverlapping()->onOneServer();
        });
    }

    /** @param class-string<Trigger> $trigger */
    private function schedule(Schedule $schedule, string $trigger): CallbackEvent
    {
        $name = 'marketing:'.array_search($trigger, RunTriggersCommand::TRIGGERS, true);

        return $schedule->call(fn () => $this->app->make($trigger)->run())
            ->name($name)
            ->withoutOverlapping(30)
            ->onOneServer();
    }
}

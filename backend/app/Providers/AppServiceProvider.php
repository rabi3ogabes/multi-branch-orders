<?php

namespace App\Providers;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Demo\DemoAccounts;
use App\Domain\Dispatch\DatabaseDriverLocator;
use App\Domain\Dispatch\DriverLocator;
use App\Domain\Dispatch\Events\DriverLocationUpdated;
use App\Domain\Dispatch\Events\OfferMade;
use App\Domain\Dispatch\Events\TripUpdated;
use App\Domain\Dispatch\Events\TripWithdrawn;
use App\Domain\Dispatch\Listeners\SyncTripWithOrder;
use App\Domain\Dispatch\RedisDriverLocator;
use App\Domain\Identity\Impersonation\Impersonation;
use App\Domain\Identity\Otp\LogOtpSender;
use App\Domain\Identity\Otp\OtpSender;
use App\Domain\Identity\Otp\PhoneNumber;
use App\Domain\Identity\Otp\WhatsAppOtpSender;
use App\Domain\Loyalty\Listeners\ApplyLoyaltyOnStatusChange;
use App\Domain\Loyalty\Listeners\AwardBadgesOnDelivery;
use App\Domain\Loyalty\Listeners\StampOnDelivery;
use App\Domain\Marketing\Attribution\AttributeOrderToCampaign;
use App\Domain\Marketing\Broadcasts\CouponsRewardIssuer;
use App\Domain\Marketing\Broadcasts\RewardIssuer;
use App\Domain\Marketing\Campaigns\CampaignCatalog;
use App\Domain\Marketing\Campaigns\DatabaseCampaignCatalog;
use App\Domain\Marketing\Campaigns\DefaultMarketingSender;
use App\Domain\Marketing\Campaigns\MarketingSender;
use App\Domain\Marketing\Models\Broadcast;
use App\Domain\Marketing\Models\Campaign;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Domain\Notifications\Listeners\AlertManagersOfUnacceptedOrder;
use App\Domain\Notifications\Listeners\NotifyCustomerOfOrderStatus;
use App\Domain\Notifications\Listeners\SendBranchOrderPush;
use App\Domain\Notifications\Listeners\SendDriverPush;
use App\Domain\Notifications\Listeners\SyncCustomerTopics;
use App\Domain\Notifications\Push\FcmPushSender;
use App\Domain\Notifications\Push\LogPushSender;
use App\Domain\Notifications\Push\PushSender;
use App\Domain\Notifications\Push\PushTopics;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use App\Domain\Orders\Events\CustomerCheckedIn;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;
use App\Domain\Orders\Events\OrderRerouted;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Listeners\ReevaluateBranchLoad;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Scheduling\InProcess;
use App\Domain\Shared\Settings\SettingsService;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Tracking\Listeners\BroadcastDriverPosition;
use App\Domain\Tracking\Listeners\BroadcastTrackingUpdate;
use App\Models\User;
use App\Policies\BranchPolicy;
use App\Policies\BrandPolicy;
use App\Policies\BroadcastPolicy;
use App\Policies\CampaignPolicy;
use App\Policies\MenuPolicy;
use App\Policies\OrderPolicy;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsService::class);
        // Per request (and per Octane request): who may see which brands/branches.
        $this->app->scoped(TenantContext::class);

        $this->app->bind(OtpSender::class, fn ($app) => match (config('platform.otp.driver')) {
            'log' => new LogOtpSender,
            'whatsapp' => new WhatsAppOtpSender($app->make(WhatsAppGateway::class), (string) config('platform.otp.whatsapp_template')),
            default => throw new \InvalidArgumentException('Unknown OTP driver ['.config('platform.otp.driver').'].'),
        });

        // Push to the apps: log (dev/test) or Firebase (PUSH_DRIVER=fcm).
        // Topic membership (brand/area broadcasts) uses the same driver.
        $push = fn ($app) => match (config('platform.push.driver')) {
            'log' => new LogPushSender,
            'fcm' => new FcmPushSender(
                $app->make(Cache::class),
                (string) config('platform.push.fcm.project_id'),
                (string) config('platform.push.fcm.credentials'),
            ),
            default => throw new \InvalidArgumentException('Unknown push driver ['.config('platform.push.driver').'].'),
        };
        $this->app->bind(PushSender::class, $push);
        $this->app->bind(PushTopics::class, $push);

        // Marketing engine: campaigns from the database; every marketing
        // message goes through the sender (caps, quiet hours, opt-outs).
        $this->app->singleton(CampaignCatalog::class, DatabaseCampaignCatalog::class);
        $this->app->bind(MarketingSender::class, DefaultMarketingSender::class);
        $this->app->bind(RewardIssuer::class, CouponsRewardIssuer::class);

        // Live driver search: Redis GEO (production) or the drivers table.
        $this->app->bind(DriverLocator::class, fn ($app) => match (config('platform.dispatch.locator')) {
            'redis' => $app->make(RedisDriverLocator::class),
            'database' => new DatabaseDriverLocator,
            default => throw new \InvalidArgumentException('Unknown dispatch locator ['.config('platform.dispatch.locator').'].'),
        });
    }

    public function boot(): void
    {
        // First in the schedule because tasks run in the order they are added:
        // a waiting order or driver must not wait behind reports and campaigns,
        // least of all when the server is busy. The commands are in routes/console.php.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            foreach (['orders:watch-acceptance', 'dispatch:tick'] as $check) {
                InProcess::command($schedule, $check)->everyTenSeconds()->withoutOverlapping(5)->onOneServer();
            }
        });

        // Catch lazy loading, silently discarded attributes and missing
        // attributes while developing. Production stays lenient.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Per user when signed in, per IP otherwise. Busy branch tablets poll
        // and act a lot, so the limit is generous.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(180)->by($request->user()?->id ?: $request->ip());
        });

        // OTP: a code request per phone per minute, a few per hour, and a cap
        // per IP so one device can't spray many numbers.
        // Quotes are recalculated on every cart change: generous, per user or IP.
        RateLimiter::for('quote', fn (Request $request) => Limit::perMinute(60)->by($request->user('sanctum')?->getAuthIdentifier() ?: $request->ip()));

        // The phone is normalised first, so "+966 50…" and "050…" share a bucket.
        RateLimiter::for('otp', function (Request $request) {
            $phone = self::throttlePhone($request);

            // Demo sites: the seeded accounts sign in and out all day, and no
            // code is ever sent, so their numbers are not limited.
            if (DemoAccounts::enabled() && DemoAccounts::isDemoPhone($phone)) {
                return Limit::none();
            }

            return [
                Limit::perMinute(1)->by('otp:phone:'.$phone),
                Limit::perHour(5)->by('otp:phone-hour:'.$phone),
                Limit::perHour(20)->by('otp:ip:'.$request->ip()),
            ];
        });

        // Code checks: per IP (one device guessing many numbers) and per phone
        // (many devices guessing one number). OtpService also locks a phone
        // after too many wrong codes across codes.
        RateLimiter::for('otp-verify', function (Request $request) {
            return [
                Limit::perMinute(10)->by('otp-verify:ip:'.$request->ip()),
                Limit::perMinutes(10, 10)->by('otp-verify:phone:'.self::throttlePhone($request)),
            ];
        });

        // Domain models live outside App\Models, so register their policies.
        Gate::policy(Brand::class, BrandPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(Category::class, MenuPolicy::class);
        Gate::policy(Product::class, MenuPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Campaign::class, CampaignPolicy::class);
        Gate::policy(Broadcast::class, BroadcastPolicy::class);

        // Signing out while viewing as a manager still closes the audit trail.
        Event::listen(Logout::class, function (Logout $event): void {
            app(Impersonation::class)->endBySignOut($event->user instanceof User ? $event->user : null);
        });

        // Order events drive the automations (see Domain\Orders\Events).
        Event::listen(OrderStatusChanged::class, ReevaluateBranchLoad::class);
        Event::listen([OrderStatusChanged::class, OrderAcceptanceEscalated::class, OrderRerouted::class, CustomerCheckedIn::class], SendBranchOrderPush::class);

        // Dispatch: trips follow their orders; drivers get pushed.
        Event::listen(OrderStatusChanged::class, SyncTripWithOrder::class);
        Event::listen([OfferMade::class, TripWithdrawn::class, TripUpdated::class], SendDriverPush::class);

        // Customer experience: points follow the order; the public tracking
        // page follows the order and its driver.
        Event::listen(OrderStatusChanged::class, ApplyLoyaltyOnStatusChange::class);
        Event::listen(OrderStatusChanged::class, StampOnDelivery::class);
        Event::listen(OrderStatusChanged::class, AwardBadgesOnDelivery::class);
        Event::listen([OrderStatusChanged::class, OrderRerouted::class, CustomerCheckedIn::class], BroadcastTrackingUpdate::class);
        Event::listen(DriverLocationUpdated::class, BroadcastDriverPosition::class);

        // Notifications hub: customers hear about their order on the cheapest
        // channel that reaches them; managers hear about unaccepted orders;
        // delivered orders join the customer to the brand and area topics.
        Event::listen([OrderStatusChanged::class, OrderRerouted::class], NotifyCustomerOfOrderStatus::class);
        Event::listen(OrderAcceptanceEscalated::class, AlertManagersOfUnacceptedOrder::class);
        Event::listen(OrderStatusChanged::class, SyncCustomerTopics::class);

        // Marketing: orders are credited to the campaign message that won them.
        Event::listen(OrderStatusChanged::class, AttributeOrderToCampaign::class);
    }

    /** The request's phone in E.164 when it parses, else as sent (for throttle keys). */
    private static function throttlePhone(Request $request): string
    {
        $phone = $request->input('phone');
        if (! is_string($phone)) {
            return '';
        }

        return PhoneNumber::normalize($phone) ?? $phone;
    }
}

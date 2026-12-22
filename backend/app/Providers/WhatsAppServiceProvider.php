<?php

namespace App\Providers;

use App\Domain\Notifications\WhatsApp\CloudWhatsAppGateway;
use App\Domain\Notifications\WhatsApp\ConversationWindow;
use App\Domain\Notifications\WhatsApp\DatabaseConversationWindow;
use App\Domain\Notifications\WhatsApp\DatabaseWhatsAppTemplates;
use App\Domain\Notifications\WhatsApp\LogWhatsAppGateway;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppInboundMessage;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppLinkToken;
use App\Domain\Notifications\WhatsApp\TemplateSync;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use App\Domain\Notifications\WhatsApp\WhatsAppTemplates;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * WhatsApp Cloud API: the gateway (log or cloud), the service window and template
 * lookups the notification router uses, the Meta webhook and ordering-link routes, and
 * the daily template sync and clean-up.
 */
class WhatsAppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WhatsAppGateway::class, fn ($app) => match (config('whatsapp.driver')) {
            'log' => new LogWhatsAppGateway,
            'cloud' => new CloudWhatsAppGateway(
                $app->make(Http::class),
                (string) config('whatsapp.cloud.graph_url'),
                (string) config('whatsapp.cloud.api_version'),
                (string) config('whatsapp.cloud.phone_number_id'),
                (string) config('whatsapp.cloud.access_token'),
                (int) config('whatsapp.cloud.timeout', 10),
            ),
            default => throw new \InvalidArgumentException('Unknown WhatsApp driver ['.config('whatsapp.driver').'].'),
        });

        $this->app->bind(ConversationWindow::class, DatabaseConversationWindow::class);
        $this->app->bind(WhatsAppTemplates::class, DatabaseWhatsAppTemplates::class);
    }

    public function boot(): void
    {
        // Meta batches and retries deliveries from a handful of addresses: generous per IP.
        RateLimiter::for('whatsapp-webhook', fn (Request $request) => Limit::perMinute((int) config('whatsapp.webhook_rate_per_minute', 1200))->by('whatsapp-webhook:'.$request->ip()));

        $this->loadRoutesFrom(base_path('routes/webhooks.php'));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Skipped, not failed, until WhatsApp is set up: a nightly failure would only be noise.
            $schedule->command('whatsapp:sync-templates')->dailyAt('03:15')->withoutOverlapping()->onOneServer()
                ->when(fn (): bool => TemplateSync::configured());

            $schedule->call(function (): void {
                $before = now()->subDays((int) config('whatsapp.retention_days', 90));
                WhatsAppLinkToken::query()->where('expires_at', '<', now()->subDay())->delete();
                WhatsAppInboundMessage::query()->where('received_at', '<', $before)->delete();
            })->name('whatsapp:prune')->dailyAt('03:30')->onOneServer();
        });
    }
}

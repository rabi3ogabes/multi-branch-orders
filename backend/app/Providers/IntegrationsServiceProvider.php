<?php

namespace App\Providers;

use App\Domain\Integrations\Integrations;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

/**
 * Providers saved in the admin replace the server's settings: once every
 * request has booted, and before every queued job (workers run for days).
 */
class IntegrationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Integrations::class);
    }

    public function boot(): void
    {
        $this->app->booted(fn () => $this->app->make(Integrations::class)->apply());

        Queue::before(fn () => $this->app->make(Integrations::class)->apply());
    }
}

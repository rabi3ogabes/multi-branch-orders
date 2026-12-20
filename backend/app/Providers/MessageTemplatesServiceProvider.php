<?php

namespace App\Providers;

use App\Domain\Notifications\Templates\TemplateLoader;
use App\Domain\Notifications\Templates\TemplateOverrides;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

/**
 * HQ's message wording, laid over the notifications lines, and kept current
 * in queue workers that run for days.
 */
class MessageTemplatesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TemplateOverrides::class);
        $this->app->extend('translation.loader', fn (Loader $loader) => new TemplateLoader($loader));
    }

    public function boot(): void
    {
        Queue::before(fn () => $this->app->make(TemplateOverrides::class)->refresh());
    }
}

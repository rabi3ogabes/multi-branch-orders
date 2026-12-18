<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Long queue waits (horizon.waits) and failing supervisors are e-mailed
        // here when set; HQ also gets ops alerts on the control tower.
        $email = config('horizon.alert_email');
        if (is_string($email) && $email !== '') {
            Horizon::routeMailNotificationsTo($email);
        }
    }

    /**
     * Register the Horizon gate.
     *
     * This gate determines who can access Horizon in non-local environments.
     */
    protected function gate(): void
    {
        // Active HQ admins, signed in to the admin panel (web session).
        Gate::define('viewHorizon', fn ($user = null): bool => $user instanceof User && $user->is_active && $user->isHqAdmin());
    }
}

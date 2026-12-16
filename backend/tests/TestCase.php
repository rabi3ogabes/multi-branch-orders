<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    //

    /**
     * Sign in as one of the apps would: a token with that app's ability
     * (customer, driver or restaurant).
     */
    protected function actingAsApp(User $user, string $app): static
    {
        Sanctum::actingAs($user, ['app:'.$app]);

        return $this;
    }
}

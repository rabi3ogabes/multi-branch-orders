<?php

use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->path = storage_path('framework/testing/loadtest-'.uniqid().'.json');
});

afterEach(function () {
    File::delete($this->path);
});

it('seeds customers and online drivers and writes their app tokens', function () {
    // A Wednesday evening, when every demo branch is open (the quote below needs one).
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00:00', 'UTC'));
    $this->seed(DatabaseSeeder::class);

    $this->artisan('loadtest:prepare', ['--customers' => 4, '--drivers' => 3, '--output' => $this->path])->assertSuccessful();

    $file = json_decode((string) File::get($this->path), true);
    expect($file['customers'])->toHaveCount(4)
        ->and($file['drivers'])->toHaveCount(3)
        ->and($file['customers'][0]['target'])->toHaveKeys(['brand_id', 'lat', 'lng', 'items'])
        ->and($file['customers'][0]['target']['items'][0])->toHaveKeys(['product_id', 'quantity', 'option_ids']);

    $customer = PersonalAccessToken::findToken($file['customers'][0]['token']);
    $driver = PersonalAccessToken::findToken($file['drivers'][0]['token']);
    expect($customer?->can('app:customer'))->toBeTrue()
        ->and($driver?->can('app:driver'))->toBeTrue()
        ->and(Driver::withoutGlobalScopes()->where('user_id', $driver?->tokenable_id)->value('status'))->toBe(DriverStatus::Available);

    // The tokens work against the real API: a quote and a location ping.
    $this->withToken($file['customers'][0]['token'])
        ->postJson('/api/v1/orders/quote', [...$file['customers'][0]['target'], 'type' => 'delivery'])
        ->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($file['drivers'][0]['token'])
        ->postJson('/api/v1/driver/locations', ['points' => [['lat' => $file['drivers'][0]['lat'], 'lng' => $file['drivers'][0]['lng'], 'recorded_at' => now()->toIso8601String()]]])
        ->assertOk();
});

it('reuses the accounts and revokes old load-test tokens when run again', function () {
    $this->seed(DatabaseSeeder::class);

    $this->artisan('loadtest:prepare', ['--customers' => 2, '--drivers' => 1, '--output' => $this->path])->assertSuccessful();
    $first = json_decode((string) File::get($this->path), true);
    $users = User::query()->count();

    $this->artisan('loadtest:prepare', ['--customers' => 2, '--drivers' => 1, '--output' => $this->path])->assertSuccessful();

    expect(User::query()->count())->toBe($users)
        ->and(PersonalAccessToken::findToken($first['customers'][0]['token']))->toBeNull()
        ->and(PersonalAccessToken::query()->where('name', 'loadtest')->count())->toBe(3);
});

it('refuses in production unless forced', function () {
    $this->app->detectEnvironment(fn () => 'production');

    $this->artisan('loadtest:prepare', ['--customers' => 1, '--drivers' => 0, '--output' => $this->path])
        ->expectsOutputToContain('Refusing in production')
        ->assertFailed();
    expect(File::exists($this->path))->toBeFalse();
});

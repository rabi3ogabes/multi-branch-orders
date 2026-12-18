<?php

use App\Domain\Branches\Models\Company;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Identity\Enums\Role;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

it('schedules dispatch:tick every 10 seconds on one server', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'dispatch:tick'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->repeatSeconds)->toBe(10)
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});

it('runs a dispatch tick from the console', function () {
    $kit = OrderKit::build();
    $kit->driver();
    $kit->deliveryOrder($kit->north);

    $this->artisan('dispatch:tick')
        ->expectsOutputToContain('Planned 1 (new trips 1), offered 1')
        ->assertSuccessful();
});

it('seeds the two demo drivers near West Bay', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $drivers = Driver::query()->with(['user', 'company'])->get();
    expect($drivers)->toHaveCount(2)
        ->and($drivers->pluck('user.phone')->sort()->values()->all())->toBe(['+97455000005', '+97455000006'])
        ->and($drivers->every(fn (Driver $d) => $d->status->value === 'offline' && $d->company->slug === 'saffron-table'))->toBeTrue()
        ->and($drivers->every(fn (Driver $d) => abs((float) $d->last_lat - 25.3215) < 0.01))->toBeTrue();
});

it('runs the zero-click demo to a delivered order', function () {
    $this->seed(DatabaseSeeder::class);

    $this->artisan('dispatch:demo', ['--drivers' => 2])
        ->expectsOutputToContain('No manual dispatch steps.')
        ->assertSuccessful();

    // Order notes are encrypted at rest, so the demo order is found in PHP.
    $demo = Order::query()->get()->filter(fn (Order $order) => $order->notes === 'Dispatch demo');
    expect($demo)->toHaveCount(1)
        ->and($demo->sole()->status->value)->toBe('delivered');
});

it('lets only the company\'s HQ admins watch dispatch alerts', function () {
    $kit = OrderKit::build();
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    app(BroadcastManager::class)->purge('reverb');
    require base_path('routes/channels.php');
    $canJoin = fn (User $user, string $app, string $channel): bool => $this->actingAsApp($user, $app)
        ->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-'.$channel])
        ->status() === 200;

    $admin = User::factory()->staff(Role::HqAdmin, $kit->company->id)->create();
    $otherAdmin = User::factory()->staff(Role::HqAdmin, Company::factory()->create()->id)->create();
    $driver = $kit->driver();

    expect($canJoin($admin, 'restaurant', 'dispatch.'.$kit->company->id))->toBeTrue()
        ->and($canJoin($otherAdmin, 'restaurant', 'dispatch.'.$kit->company->id))->toBeFalse()
        ->and($canJoin($kit->northStaff, 'restaurant', 'dispatch.'.$kit->company->id))->toBeFalse()
        ->and($canJoin($driver->user, 'driver', 'driver.'.$driver->user_id))->toBeTrue()
        ->and($canJoin($kit->driver()->user, 'driver', 'driver.'.$driver->user_id))->toBeFalse();
});

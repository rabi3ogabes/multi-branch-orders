<?php

use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Events\TripUpdated;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    $this->staff = fn () => $this->actingAsApp($this->kit->northStaff, 'restaurant');
});

it('lists online drivers with what each one carries, the best pick first', function () {
    $near = $this->kit->driver(24.7010, 46.7000);
    $far = $this->kit->driver(24.7600, 46.7000);
    $silent = $this->kit->driver(24.7005, 46.7000, ['last_seen_at' => CarbonImmutable::now()->subHour()]);
    $this->kit->driver(24.7010, 46.7000, ['status' => DriverStatus::Offline]);

    // $far collects one order from this branch: still assignable, with 1 order.
    $order = $this->kit->deliveryOrder($this->kit->north);
    ($this->staff)()->postJson("/api/v1/orders/{$order->code}/driver", ['driver_id' => $far->id])->assertOk();

    $rows = ($this->staff)()->getJson("/api/v1/branches/{$this->kit->north->id}/drivers")
        ->assertOk()
        ->json('data');

    expect(array_column($rows, 'id'))->toBe([$near->id, $far->id, $silent->id])
        ->and($rows[0])->toMatchArray(['active_orders' => 0, 'assignable' => true, 'live' => true, 'here' => false, 'busy' => null])
        ->and($rows[1])->toMatchArray(['active_orders' => 1, 'assignable' => true, 'here' => true, 'status' => 'on_trip'])
        ->and($rows[2])->toMatchArray(['live' => false, 'assignable' => false, 'busy' => 'not_reporting'])
        ->and($rows[0]['distance_km'])->toBeFloat()
        ->and($rows[0])->toHaveKeys(['name', 'phone', 'vehicle', 'last_seen_at']);
});

it('won’t hand an order to a driver whose phone isn’t reporting: the sweep would take it straight back', function () {
    // "Available", but the app last reported this morning: the case on live.
    $silent = $this->kit->driver(24.7010, 46.7000, ['last_seen_at' => CarbonImmutable::now()->subHours(9)]);
    $order = $this->kit->deliveryOrder($this->kit->north);

    ($this->staff)()->postJson("/api/v1/orders/{$order->code}/driver", ['driver_id' => $silent->id])
        ->assertStatus(409)
        ->assertJsonPath('errors.status.0', __('driver.errors.not_reporting'));
    expect($order->refresh()->driver_id)->toBeNull()
        ->and($silent->refresh()->status)->toBe(DriverStatus::Available);

    // Once the phone reports again, the order goes through and stays with them.
    $silent->forceFill(['last_seen_at' => CarbonImmutable::now()])->save();
    ($this->staff)()->postJson("/api/v1/orders/{$order->code}/driver", ['driver_id' => $silent->id])->assertOk();
    app(Dispatcher::class)->sweep();
    expect($order->refresh()->status->value)->toBe('driver_assigned')
        ->and($order->driver_id)->toBe($silent->user_id);
});

it('follows the branch’s own silence limit', function () {
    $this->kit->setting('dispatch.reassign_offline_seconds', 600);
    $driver = $this->kit->driver(24.7010, 46.7000, ['last_seen_at' => CarbonImmutable::now()->subMinutes(5)]);

    $rows = ($this->staff)()->getJson("/api/v1/branches/{$this->kit->north->id}/drivers")->json('data');
    expect($rows[0])->toMatchArray(['id' => $driver->id, 'assignable' => true, 'busy' => null, 'live' => false]);
});

it('keeps another branch out of this branch’s drivers', function () {
    $this->actingAsApp($this->kit->southStaff, 'restaurant')
        ->getJson("/api/v1/branches/{$this->kit->north->id}/drivers")
        ->assertNotFound();
});

it('hands an order the dispatcher hasn’t planned yet to the chosen driver', function () {
    Event::fake([TripUpdated::class]);
    $driver = $this->kit->driver();
    $order = $this->kit->deliveryOrder($this->kit->north);
    expect($order->trip_id)->toBeNull();

    ($this->staff)()->postJson("/api/v1/orders/{$order->code}/driver", ['driver_id' => $driver->id])
        ->assertOk()
        ->assertJsonPath('data.status', 'driver_assigned')
        ->assertJsonPath('data.driver.id', $driver->id)
        ->assertJsonPath('data.driver.name', $driver->user->name);

    $trip = Trip::query()->findOrFail($order->refresh()->trip_id);
    expect($trip->status)->toBe(TripStatus::Assigned)
        ->and($trip->driver_id)->toBe($driver->id)
        ->and($driver->refresh()->status)->toBe(DriverStatus::OnTrip)
        ->and($order->driver_id)->toBe($driver->user_id);
    Event::assertDispatched(TripUpdated::class, fn (TripUpdated $e) => $e->userId === $driver->user_id && $e->notify === TripUpdated::ASSIGNED);
});

it('takes an order away from the driver it is being offered to', function () {
    $offered = $this->kit->driver(24.7010, 46.7000);
    $order = $this->kit->deliveryOrder($this->kit->north);
    app(Dispatcher::class)->sweep();
    $offer = DriverOffer::query()->where('driver_id', $offered->id)->where('status', OfferStatus::Pending)->firstOrFail();
    $chosen = $this->kit->driver(24.7300, 46.7000);

    ($this->staff)()->postJson("/api/v1/orders/{$order->code}/driver", ['driver_id' => $chosen->id])
        ->assertOk()
        ->assertJsonPath('data.driver.id', $chosen->id);

    expect($offer->refresh()->status)->toBe(OfferStatus::Withdrawn)
        ->and($order->refresh()->trip_id)->toBe($offer->trip_id);
});

it('adds a second order to a driver already collecting here', function () {
    $driver = $this->kit->driver();
    $first = $this->kit->deliveryOrder($this->kit->north);
    $second = $this->kit->deliveryOrder($this->kit->north, 24.7200, 46.7100);
    ($this->staff)()->postJson("/api/v1/orders/{$first->code}/driver", ['driver_id' => $driver->id])->assertOk();

    ($this->staff)()->postJson("/api/v1/orders/{$second->code}/driver", ['driver_id' => $driver->id])
        ->assertOk()
        ->assertJsonPath('data.status', 'driver_assigned');

    expect($second->refresh()->trip_id)->toBe($first->refresh()->trip_id);
    ($this->staff)()->getJson("/api/v1/branches/{$this->kit->north->id}/drivers")
        ->assertJsonPath('data.0.active_orders', 2);
});

it('refuses a driver who is out on the road or busy at another branch', function () {
    $driver = $this->kit->driver();
    $south = $this->kit->deliveryOrder($this->kit->south);
    $this->actingAsApp($this->kit->southStaff, 'restaurant')
        ->postJson("/api/v1/orders/{$south->code}/driver", ['driver_id' => $driver->id])->assertOk();
    $order = $this->kit->deliveryOrder($this->kit->north);

    ($this->staff)()->postJson("/api/v1/orders/{$order->code}/driver", ['driver_id' => $driver->id])
        ->assertStatus(409)
        ->assertJsonPath('errors.status.0', __('driver.errors.busy_elsewhere'));

    $rows = ($this->staff)()->getJson("/api/v1/branches/{$this->kit->north->id}/drivers")->json('data');
    expect($rows[0])->toMatchArray(['assignable' => false, 'busy' => 'elsewhere', 'active_orders' => 1]);
});

it('refuses an order that already has a driver or isn’t a delivery', function () {
    $driver = $this->kit->driver();
    $other = $this->kit->driver(24.7020, 46.7000);
    $order = $this->kit->deliveryOrder($this->kit->north);
    app(TripFlow::class)->assignOrder($order, $driver, $this->kit->northStaff);
    $pickup = $this->kit->order($this->kit->north, ['status' => 'ready', 'type' => 'pickup']);

    foreach ([$order, $pickup] as $target) {
        ($this->staff)()->postJson("/api/v1/orders/{$target->code}/driver", ['driver_id' => $other->id])
            ->assertStatus(409)
            ->assertJsonPath('errors.status.0', __('driver.errors.not_assignable'));
    }
});

it('refuses an offline driver and another branch’s order', function () {
    $offline = $this->kit->driver(overrides: ['status' => DriverStatus::Offline]);
    $order = $this->kit->deliveryOrder($this->kit->north);

    ($this->staff)()->postJson("/api/v1/orders/{$order->code}/driver", ['driver_id' => $offline->id])
        ->assertStatus(409)
        ->assertJsonPath('errors.status.0', __('driver.errors.not_available'));

    $this->actingAsApp($this->kit->southStaff, 'restaurant')
        ->postJson("/api/v1/orders/{$order->code}/driver", ['driver_id' => $this->kit->driver()->id])
        ->assertNotFound();
    expect(Order::query()->find($order->id)?->driver_id)->toBeNull();
});

<?php

use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\DispatchSettings;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Events\TripUpdated;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    $this->dispatcher = app(Dispatcher::class);
    $this->tick = fn () => $this->dispatcher->sweep(CarbonImmutable::now());
});

it('dispatches just in time: ready_at − median ETA − arrival buffer', function () {
    $this->kit->setting('dispatch.arrival_buffer_minutes', 2);
    // ~2.2 km away: 2.2 × 1.3 at 25 km/h ≈ 6.9 min.
    $driver = $this->kit->driver(24.7200, 46.7000);
    $now = CarbonImmutable::now();
    $order = $this->kit->deliveryOrder($this->kit->north, overrides: [
        'status' => 'preparing', 'ready_at' => $now->addMinutes(20), 'ready_actual_at' => null,
    ]);

    $eta = $this->dispatcher->medianEtaSeconds($this->kit->north, DispatchSettings::for($this->kit->north), $now);
    $dispatchAt = $this->dispatcher->dispatchAt($order, $this->kit->north, $now);
    expect($eta)->toBeGreaterThan(380)->toBeLessThan(450)
        ->and($dispatchAt->equalTo($now->addMinutes(20)->subSeconds($eta)->subMinutes(2)))->toBeTrue();

    ($this->tick)();
    expect($order->refresh()->trip_id)->toBeNull();

    $this->travelTo($dispatchAt->subSeconds(5));
    $driver->forceFill(['last_seen_at' => CarbonImmutable::now()])->save();
    ($this->tick)();
    expect($order->refresh()->trip_id)->toBeNull();

    $this->travelTo($dispatchAt);
    $driver->forceFill(['last_seen_at' => CarbonImmutable::now()])->save();
    ($this->tick)();
    expect($order->refresh()->trip_id)->not->toBeNull()
        ->and(DriverOffer::query()->where('driver_id', $driver->id)->exists())->toBeTrue();
});

it('falls back to a 5 minute ETA when no driver is around', function () {
    $now = CarbonImmutable::now();
    $order = $this->kit->deliveryOrder($this->kit->north, overrides: ['status' => 'accepted', 'ready_at' => $now->addMinutes(10), 'ready_actual_at' => null]);

    expect($this->dispatcher->medianEtaSeconds($this->kit->north, DispatchSettings::for($this->kit->north), $now))->toBe(300)
        ->and($this->dispatcher->dispatchAt($order, $this->kit->north, $now)->equalTo($now->addMinutes(3)))->toBeTrue();
});

it('batches ready orders going the same way into one trip with stop numbers', function () {
    $this->kit->deliveryOrder($this->kit->north, 24.7250, 46.7000);
    $this->kit->deliveryOrder($this->kit->north, 24.7120, 46.7005);
    $this->kit->deliveryOrder($this->kit->north, 24.6800, 46.7000); // south: its own trip

    ($this->tick)();

    expect(Trip::query()->count())->toBe(2);
    $batched = Trip::query()->withCount('orders')->orderByDesc('orders_count')->first();
    $stops = $batched->orders->map(fn ($o) => [$o->trip_sequence, $o->delivery_lat])->all();
    expect($batched->orders_count)->toBe(2)
        ->and($stops)->toBe([[1, 24.712], [2, 24.725]])
        ->and((float) $batched->distance_km)->toBeGreaterThan(3.0);
});

it('caps a trip at max_orders_per_trip', function () {
    $this->kit->setting('dispatch.max_orders_per_trip', 2);
    foreach ([24.7100, 24.7120, 24.7140] as $lat) {
        $this->kit->deliveryOrder($this->kit->north, $lat, 46.7000);
    }
    ($this->tick)();

    expect(Trip::query()->count())->toBe(2);
});

it('does not batch across branches', function () {
    $this->kit->deliveryOrder($this->kit->north, 24.7100, 46.7000);
    $this->kit->deliveryOrder($this->kit->south, 24.6900, 46.7000);
    ($this->tick)();

    expect(Trip::query()->count())->toBe(2);
});

it('adds a new order to an assigned trip whose driver has not reached the branch', function () {
    Event::fake([TripUpdated::class]);
    $driver = $this->kit->driver(24.7200, 46.7000);
    $this->kit->deliveryOrder($this->kit->north, 24.7150, 46.7000);
    ($this->tick)();
    $offer = DriverOffer::query()->where('status', OfferStatus::Pending)->sole();
    $trip = app(TripFlow::class)->accept($driver, $offer);

    $second = $this->kit->deliveryOrder($this->kit->north, 24.7180, 46.7004);
    $driver->forceFill(['last_seen_at' => CarbonImmutable::now()])->save();
    ($this->tick)();

    expect($second->refresh()->trip_id)->toBe($trip->id)
        ->and($second->status)->toBe(OrderStatus::DriverAssigned)
        ->and($second->driver_id)->toBe($driver->user_id);
    Event::assertDispatched(TripUpdated::class, fn (TripUpdated $e) => $e->notify === TripUpdated::ORDER_ADDED && $e->userId === $driver->user_id);
});

it('takes a cancelled order off its trip and cancels an empty trip', function () {
    $order = $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $trip = Trip::query()->sole();

    app(OrderStateMachine::class)->transition($order->refresh(), OrderStatus::CancelledByBranch, Actor::staff($this->kit->northStaff), ['reason' => 'out_of_stock']);

    expect($order->refresh()->trip_id)->toBeNull()
        ->and($trip->refresh()->status->value)->toBe('cancelled')
        ->and(DriverOffer::query()->where('trip_id', $trip->id)->where('status', OfferStatus::Pending)->exists())->toBeFalse();
});

it('ignores pickup orders', function () {
    $this->kit->deliveryOrder($this->kit->north, overrides: ['type' => 'pickup', 'delivery_lat' => null, 'delivery_lng' => null]);
    ($this->tick)();

    expect(Trip::query()->count())->toBe(0);
});

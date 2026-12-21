<?php

use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Events\DispatchAlert;
use App\Domain\Dispatch\Events\OfferMade;
use App\Domain\Dispatch\Events\OfferWithdrawn;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\OfferCascade;
use App\Domain\Drivers\Models\DriverOffer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    $this->tick = fn () => app(Dispatcher::class)->sweep(CarbonImmutable::now());
    $this->offerOf = fn ($driver) => DriverOffer::query()->where('driver_id', $driver->id)->latest('id')->first();
    $this->seen = function (...$drivers) {
        foreach ($drivers as $driver) {
            $driver->forceFill(['last_seen_at' => CarbonImmutable::now()])->save();
        }
    };
});

it('offers a ready order to the best-scoring nearby driver', function () {
    Event::fake([OfferMade::class]);
    $near = $this->kit->driver(24.7010, 46.7000);
    $far = $this->kit->driver(24.7200, 46.7000);
    $order = $this->kit->deliveryOrder($this->kit->north);

    $tally = ($this->tick)();

    expect($tally)->toMatchArray(['planned' => 1, 'trips' => 1, 'offered' => 1]);
    $trip = Trip::query()->sole();
    expect($order->refresh()->trip_id)->toBe($trip->id)
        ->and($trip->status->value)->toBe('offering')
        ->and(($this->offerOf)($near)?->status)->toBe(OfferStatus::Pending)
        ->and(($this->offerOf)($far))->toBeNull();
    Event::assertDispatched(OfferMade::class, fn (OfferMade $e) => $e->userId === $near->user_id && $e->tripId === $trip->id);
});

it('skips offline, inactive, stale and too-far drivers', function () {
    $this->kit->driver(24.7010, 46.7000, ['status' => 'offline']);
    $this->kit->driver(24.7010, 46.7000, ['active' => false]);
    $this->kit->driver(24.7010, 46.7000, ['last_seen_at' => CarbonImmutable::now()->subMinutes(5)]);
    $this->kit->driver(24.8000, 46.7000); // ~11 km away, radius 5 km
    $this->kit->deliveryOrder($this->kit->north);

    ($this->tick)();

    expect(DriverOffer::query()->count())->toBe(0)
        ->and(Trip::query()->sole()->status->value)->toBe('pending');
});

it('moves to the next driver straight away on a decline', function () {
    $first = $this->kit->driver(24.7010, 46.7000);
    $second = $this->kit->driver(24.7100, 46.7000);
    $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $offer = ($this->offerOf)($first);

    $this->actingAsApp($first->user, 'driver')
        ->postJson("/api/v1/driver/offers/{$offer->id}/decline", ['reason' => 'Too far'])
        ->assertOk()
        ->assertExactJson(['data' => ['id' => $offer->id, 'status' => 'declined']]);

    expect($offer->refresh()->status)->toBe(OfferStatus::Declined)
        ->and($offer->decline_reason)->toBe('Too far')
        ->and(($this->offerOf)($second)?->status)->toBe(OfferStatus::Pending)
        ->and(Trip::query()->sole()->misses)->toBe(1);

    // The declined driver is not offered this trip again.
    ($this->offerOf)($second)->forceFill(['status' => OfferStatus::Declined])->save();
    Trip::query()->sole()->forceFill(['status' => 'pending'])->save();
    ($this->tick)();
    expect(DriverOffer::query()->where('driver_id', $first->id)->count())->toBe(1);
});

it('expires an unanswered offer after the timeout and cascades', function () {
    Event::fake([OfferWithdrawn::class, OfferMade::class]);
    $this->kit->setting('dispatch.offer_timeout_seconds', 20);
    $first = $this->kit->driver(24.7010, 46.7000);
    $second = $this->kit->driver(24.7100, 46.7000);
    $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $offer = ($this->offerOf)($first);
    expect((int) $offer->created_at->diffInSeconds($offer->expires_at))->toBe(20);

    $this->travel(10)->seconds();
    ($this->seen)($first, $second);
    ($this->tick)();
    expect($offer->refresh()->status)->toBe(OfferStatus::Pending);

    $this->travel(11)->seconds();
    ($this->seen)($first, $second);
    ($this->tick)();

    expect($offer->refresh()->status)->toBe(OfferStatus::Expired)
        ->and(($this->offerOf)($second)?->status)->toBe(OfferStatus::Pending);
    Event::assertDispatched(OfferWithdrawn::class, fn (OfferWithdrawn $e) => $e->offerId === $offer->id && $e->reason->value === 'expired');

    // Too late to accept.
    $this->actingAsApp($first->user, 'driver')
        ->postJson("/api/v1/driver/offers/{$offer->id}/accept")
        ->assertStatus(409)
        ->assertJsonStructure(['message', 'errors' => ['offer']]);
});

it('widens the search radius after every 3 misses, up to the max', function () {
    $this->kit->setting('dispatch.search_radius_km', 2);
    $this->kit->setting('dispatch.radius_step_km', 3);
    $this->kit->setting('dispatch.max_radius_km', 6);
    $drivers = [
        $this->kit->driver(24.7010, 46.7000),
        $this->kit->driver(24.7050, 46.7000),
        $this->kit->driver(24.7100, 46.7000),
    ];
    $outer = $this->kit->driver(24.7360, 46.7000); // ~4 km: outside 2 km, inside 5 km
    $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();

    foreach ($drivers as $driver) {
        $offer = DriverOffer::query()->where('status', OfferStatus::Pending)->sole();
        expect($offer->driver_id)->toBe($driver->id);
        $this->actingAsApp($driver->user, 'driver')->postJson("/api/v1/driver/offers/{$offer->id}/decline")->assertOk();
    }

    $trip = Trip::query()->sole();
    expect($trip->misses)->toBe(3)
        ->and($trip->search_radius_km)->toEqual(5.0)
        ->and(($this->offerOf)($outer)?->status)->toBe(OfferStatus::Pending);

    // Three more misses: 5 + 3 capped at 6.
    $trip->forceFill(['misses' => 5])->save();
    app(OfferCascade::class)->miss($trip);
    expect($trip->refresh()->search_radius_km)->toEqual(6.0);
});

it('widens the ring when nobody is inside it, a step per offer window, up to the max', function () {
    // Defaults: 5 km ring, +2 km steps, 12 km at most, 30 s offer window.
    $outer = $this->kit->driver(24.7600, 46.7000); // ~6.7 km north of the branch
    $this->kit->deliveryOrder($this->kit->north);

    ($this->tick)();
    $trip = Trip::query()->sole();
    expect(DriverOffer::query()->count())->toBe(0)
        ->and($trip->search_radius_km)->toEqual(5.0);

    // One window with nobody to ask: 7 km, and the driver out there is asked.
    $this->travel(30)->seconds();
    ($this->seen)($outer);
    ($this->tick)();
    expect($trip->refresh()->search_radius_km)->toEqual(7.0)
        ->and(($this->offerOf)($outer)?->status)->toBe(OfferStatus::Pending)
        // No offer was missed: HQ still hears "no driver" if it comes to that.
        ->and($trip->misses)->toBe(0);
});

it('never widens the ring past the max while nobody is near', function () {
    $this->kit->driver(24.9000, 46.7000); // ~22 km: beyond any ring
    $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();

    $this->travel(10)->minutes();
    ($this->tick)();

    expect(Trip::query()->sole()->search_radius_km)->toEqual(12.0)
        ->and(DriverOffer::query()->count())->toBe(0);
});

it('alerts HQ when a trip stays unassigned past alert_after_minutes', function () {
    Event::fake([DispatchAlert::class]);
    $this->kit->setting('dispatch.alert_after_minutes', 3);
    $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $trip = Trip::query()->sole();

    $this->travel(2)->minutes();
    ($this->tick)();
    Event::assertNotDispatched(DispatchAlert::class);

    $this->travel(61)->seconds();
    ($this->tick)();
    ($this->tick)();

    expect($trip->refresh()->alerted_at)->not->toBeNull()
        ->and($trip->alert_reason?->value)->toBe('no_driver');
    Event::assertDispatchedTimes(DispatchAlert::class, 1);
    Event::assertDispatched(DispatchAlert::class, fn (DispatchAlert $e) => $e->companyId === $this->kit->company->id && $e->tripId === $trip->id);
});

it('skips a driver whose cash would go over the limit on a cash trip', function () {
    $loaded = $this->kit->driver(24.7010, 46.7000, ['cash_in_hand' => 45000, 'cash_limit' => 50000]);
    $other = $this->kit->driver(24.7150, 46.7000);
    $this->kit->deliveryOrder($this->kit->north, overrides: ['total' => 6400]);
    ($this->tick)();

    expect(($this->offerOf)($loaded))->toBeNull()
        ->and(($this->offerOf)($other)?->status)->toBe(OfferStatus::Pending);
});

it('still offers a card-paid trip to a driver at the cash limit', function () {
    $loaded = $this->kit->driver(24.7010, 46.7000, ['cash_in_hand' => 50000, 'cash_limit' => 50000]);
    $this->kit->deliveryOrder($this->kit->north, overrides: ['payment_method' => 'card', 'payment_status' => 'authorized']);
    ($this->tick)();

    expect(($this->offerOf)($loaded)?->status)->toBe(OfferStatus::Pending);
});

it('never offers the same driver two trips at once', function () {
    $only = $this->kit->driver(24.7010, 46.7000);
    $this->kit->deliveryOrder($this->kit->north, 24.7150, 46.7000);
    $this->kit->deliveryOrder($this->kit->north, 24.6850, 46.7000); // opposite way: second trip
    ($this->tick)();

    expect(Trip::query()->count())->toBe(2)
        ->and(DriverOffer::query()->where('driver_id', $only->id)->count())->toBe(1);
});

it('offers a trip again to a driver who missed it, after a short wait, but never to one who declined', function () {
    $this->kit->setting('dispatch.offer_timeout_seconds', 20);
    $this->kit->setting('dispatch.reoffer_after_minutes', 2);
    $missed = $this->kit->driver(24.7010, 46.7000);
    $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $first = ($this->offerOf)($missed);

    // The only driver lets it run out: nobody left to ask for now.
    $this->travel(21)->seconds();
    ($this->seen)($missed);
    ($this->tick)();
    expect($first->refresh()->status)->toBe(OfferStatus::Expired)
        ->and(DriverOffer::query()->count())->toBe(1);

    // Two minutes on, the same driver is asked again.
    $this->travel(2)->minutes();
    ($this->seen)($missed);
    ($this->tick)();
    $again = ($this->offerOf)($missed);
    expect($again->id)->not->toBe($first->id)
        ->and($again->status)->toBe(OfferStatus::Pending);

    // A decline is final for this trip, however long it waits.
    $this->actingAsApp($missed->user, 'driver')->postJson("/api/v1/driver/offers/{$again->id}/decline")->assertOk();
    $this->travel(10)->minutes();
    ($this->seen)($missed);
    ($this->tick)();
    expect(DriverOffer::query()->where('driver_id', $missed->id)->count())->toBe(2);
});

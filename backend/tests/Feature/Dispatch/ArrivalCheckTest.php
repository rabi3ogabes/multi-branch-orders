<?php

use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverOffer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

// The north branch is at (24.7000, 46.7000); the customer at (24.7150, 46.7000),
// about 1.7 km north. 0.0009° of latitude is about 100 m.
beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    $this->driver = $this->kit->driver(24.7010, 46.7000);
    $this->as = fn () => $this->actingAsApp($this->driver->user, 'driver');
    $this->atBranch = ['lat' => 24.7000, 'lng' => 46.7000];
    $this->atDoor = ['lat' => 24.7150, 'lng' => 46.7000];

    $this->onTrip = function (): array {
        $order = $this->kit->deliveryOrder($this->kit->north);
        app(Dispatcher::class)->sweep();
        $offer = DriverOffer::query()->where('driver_id', $this->driver->id)->where('status', OfferStatus::Pending)->latest('id')->firstOrFail();
        $trip = ($this->as)()->postJson("/api/v1/driver/offers/{$offer->id}/accept")->assertOk()->json('data');

        return [$trip, $order];
    };
    $this->onTheWay = function (): array {
        [$trip, $order] = ($this->onTrip)();
        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch", $this->atBranch)->assertOk();
        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/pickup", ['order_codes' => [$order->code]])->assertOk();

        return [$trip, $order->refresh()];
    };
    $this->moveDriver = function (float $lat, float $lng, ?CarbonImmutable $seen = null): void {
        Driver::withoutGlobalScopes()->whereKey($this->driver->id)->update([
            'last_lat' => $lat, 'last_lng' => $lng, 'last_seen_at' => $seen ?? CarbonImmutable::now(),
        ]);
    };
});

it('turns away "arrived at the restaurant" from across town, saying how far', function () {
    [$trip] = ($this->onTrip)();

    ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch", ['lat' => 24.7300, 'lng' => 46.7000])
        ->assertUnprocessable()
        ->assertJsonPath('errors.location.0', __('driver.errors.too_far_branch', ['distance' => '3.3 km', 'radius' => '300 m']))
        ->assertJsonPath('distance_m', 3336)
        ->assertJsonPath('radius_m', 300);

    ($this->as)()->getJson('/api/v1/driver/trips/current')->assertJsonPath('data.status', 'assigned');
    ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch", $this->atBranch)
        ->assertOk()->assertJsonPath('data.status', 'at_branch');
});

it('uses the last upload when the phone sends no position, if it is recent', function () {
    [$trip] = ($this->onTrip)();

    // Last seen ~110 m from the branch, a minute ago: fine.
    ($this->moveDriver)(24.7010, 46.7000, CarbonImmutable::now()->subMinute());
    ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch")->assertOk();
});

it('asks for location when there is no recent position at all', function () {
    [$trip] = ($this->onTrip)();
    ($this->moveDriver)(24.7000, 46.7000, CarbonImmutable::now()->subMinutes(10));

    ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch")
        ->assertUnprocessable()
        ->assertJsonPath('errors.location.0', __('driver.errors.location_unknown'));
});

it('turns away "arrived at the customer" until the driver is at the door', function () {
    [, $order] = ($this->onTheWay)();

    ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/arrived", $this->atBranch)
        ->assertUnprocessable()
        ->assertJsonPath('errors.location.0', __('driver.errors.too_far_customer', ['distance' => '1.7 km', 'radius' => '300 m']));
    expect($order->refresh()->status->value)->toBe('on_the_way');

    ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/arrived", ['lat' => 24.7130, 'lng' => 46.7000])->assertOk();
    expect($order->refresh()->status->value)->toBe('arrived');
});

it('gives a weak fix its accuracy, up to 100 m', function () {
    [, $order] = ($this->onTheWay)();
    $from = fn (float $metres) => ['lat' => 24.7150 - $metres / 111_195, 'lng' => 46.7000];

    // 450 m out: a ±2 km fix still only widens 300 m to 400 m. 350 m out, ±80 m: inside 380 m.
    ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/arrived", [...$from(450), 'accuracy' => 2000])
        ->assertUnprocessable();
    ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/arrived", [...$from(350), 'accuracy' => 80])
        ->assertOk();
});

it('checks a handover that skips "arrived", but not one after it', function () {
    [, $order] = ($this->onTheWay)();
    $deliver = fn (array $at = []) => ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/deliver", [
        'method' => 'otp', 'otp' => '4821', 'cash_collected' => $order->total, ...$at,
    ]);

    $deliver($this->atBranch)->assertUnprocessable()->assertJsonPath('errors.location.0', fn (string $m) => str_contains($m, '1.7 km'));
    expect($order->refresh()->status->value)->toBe('on_the_way');

    $deliver($this->atDoor)->assertOk()->assertJsonPath('data.status', 'completed');
});

it('lets the admin change the distance or switch the check off', function () {
    [$trip, $order] = ($this->onTrip)();
    ($this->as)()->getJson('/api/v1/driver/trips/current')->assertJsonPath('data.arrival_radius_m', 300);

    $this->kit->setting('delivery.arrival_radius_m', 5000);
    ($this->as)()->getJson('/api/v1/driver/trips/current')->assertJsonPath('data.arrival_radius_m', 5000);
    ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch", ['lat' => 24.7300, 'lng' => 46.7000])->assertOk();
    ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/pickup", ['order_codes' => [$order->code]])->assertOk();

    $this->kit->setting('delivery.arrival_check', false);
    ($this->as)()->getJson('/api/v1/driver/trips/current')->assertJsonPath('data.arrival_radius_m', null);
    ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/arrived", ['lat' => 25.3000, 'lng' => 51.5000])->assertOk();
});

it('validates the position it is sent', function () {
    [$trip] = ($this->onTrip)();

    ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch", ['lat' => 24.7])
        ->assertUnprocessable()->assertJsonValidationErrors('lng');
    ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch", ['lat' => 124.7, 'lng' => 46.7])
        ->assertUnprocessable()->assertJsonValidationErrors('lat');
});

<?php

use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\DriverFix;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Enums\WithdrawReason;
use App\Domain\Dispatch\Events\DispatchAlert;
use App\Domain\Dispatch\Events\TripWithdrawn;
use App\Domain\Dispatch\LocationIngest;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Identity\Enums\Role;
use App\Domain\Orders\Enums\OrderStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    $this->tick = fn () => app(Dispatcher::class)->sweep(CarbonImmutable::now());
    $this->flow = app(TripFlow::class);

    $this->driver = $this->kit->driver(24.7300, 46.7000); // ~3.3 km from the branch
    $this->spare = $this->kit->driver(24.7400, 46.7000, ['status' => 'offline']);
    $this->order = $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $this->trip = $this->flow->accept($this->driver, DriverOffer::query()->where('status', OfferStatus::Pending)->sole());
    $this->ping = function ($driver, float $lat, float $lng) {
        app(LocationIngest::class)->ingest($driver->refresh(), [[
            'lat' => $lat, 'lng' => $lng, 'accuracy' => 5.0, 'speed' => 0.0, 'heading' => null, 'battery' => 80,
            'recorded_at' => CarbonImmutable::now(),
        ]]);
    };
});

it('reassigns a trip when the driver goes silent for 90 s', function () {
    Event::fake([TripWithdrawn::class, DispatchAlert::class]);
    $this->travel(60)->seconds();
    ($this->tick)();
    expect($this->trip->refresh()->driver_id)->toBe($this->driver->id);

    $this->travel(31)->seconds();
    ($this->tick)();

    $trip = $this->trip->refresh();
    expect($trip->driver_id)->toBeNull()
        ->and($trip->alert_reason?->value)->toBe('driver_offline')
        ->and($this->order->refresh()->status)->toBe(OrderStatus::Ready)
        ->and($this->order->driver_id)->toBeNull()
        ->and($this->driver->refresh()->status->value)->toBe('offline');
    Event::assertDispatched(TripWithdrawn::class, fn (TripWithdrawn $e) => $e->userId === $this->driver->user_id && $e->tripId === $trip->id);
    Event::assertDispatched(DispatchAlert::class);
});

it('reassigns a stalled driver who is not getting closer', function () {
    $this->kit->setting('dispatch.reassign_stalled_minutes', 4);
    ($this->ping)($this->driver, 24.7300, 46.7000);
    foreach (range(1, 9) as $_) {
        $this->travel(30)->seconds();
        ($this->ping)($this->driver, 24.7300, 46.7001);
        ($this->tick)();
    }

    $trip = $this->trip->refresh();
    expect($trip->driver_id)->toBeNull()
        ->and($trip->alert_reason?->value)->toBe('driver_stalled')
        ->and($this->driver->refresh()->status->value)->toBe('available');

    // The spare comes online; the trip goes to them, not back to the staller.
    $this->spare->forceFill(['status' => 'available', 'last_seen_at' => CarbonImmutable::now()])->save();
    ($this->tick)();
    expect(DriverOffer::query()->where('trip_id', $trip->id)->where('status', OfferStatus::Pending)->value('driver_id'))->toBe($this->spare->id);
});

it('keeps a driver who is making progress', function () {
    ($this->ping)($this->driver, 24.7300, 46.7000);
    foreach (range(1, 9) as $i) {
        $this->travel(30)->seconds();
        ($this->ping)($this->driver, 24.7300 - $i * 0.002, 46.7000);
        ($this->tick)();
    }

    expect($this->trip->refresh()->driver_id)->toBe($this->driver->id);
});

it('never reassigns after pickup, it alerts HQ instead', function () {
    Event::fake([TripWithdrawn::class, DispatchAlert::class]);
    $this->flow->arrivedAtBranch($this->driver, $this->trip, fix: new DriverFix((float) $this->kit->north->lat, (float) $this->kit->north->lng));
    $this->flow->pickup($this->driver, $this->trip->refresh(), [$this->order->code]);

    $this->travel(5)->minutes();
    ($this->tick)();
    ($this->tick)();

    $trip = $this->trip->refresh();
    expect($trip->driver_id)->toBe($this->driver->id)
        ->and($trip->status->value)->toBe('picked_up')
        ->and($trip->alert_reason?->value)->toBe('driver_offline');
    Event::assertNotDispatched(TripWithdrawn::class);
    Event::assertDispatchedTimes(DispatchAlert::class, 1);
});

it('keeps a driver picked by hand who is slow to move, and alerts HQ once', function () {
    $this->kit->setting('dispatch.reassign_stalled_minutes', 4);
    $trip = $this->flow->withdraw($this->trip, WithdrawReason::Manual);
    $this->spare->forceFill(['status' => 'available'])->save();
    ($this->ping)($this->spare, 24.7400, 46.7000);
    $staff = User::factory()->staff(Role::BranchStaff, $this->kit->company->id)->create();
    $trip = $this->flow->assign($trip->refresh(), $this->spare->refresh(), $staff);
    expect($trip->assigned_by)->toBe($staff->id);
    Event::fake([TripWithdrawn::class, DispatchAlert::class]);

    // 4.4 km away and not moving for 5 minutes.
    foreach (range(1, 10) as $_) {
        $this->travel(30)->seconds();
        ($this->ping)($this->spare, 24.7400, 46.7001);
        ($this->tick)();
    }

    $trip = $this->trip->refresh();
    expect($trip->driver_id)->toBe($this->spare->id)
        ->and($trip->status->value)->toBe('assigned')
        ->and($trip->alert_reason?->value)->toBe('driver_stalled')
        ->and($this->order->refresh()->status)->toBe(OrderStatus::DriverAssigned);
    Event::assertNotDispatched(TripWithdrawn::class);
    Event::assertDispatchedTimes(DispatchAlert::class, 1);
});

it('still takes a trip back from a driver picked by hand whose phone goes silent', function () {
    $trip = $this->flow->withdraw($this->trip, WithdrawReason::Manual);
    $this->spare->forceFill(['status' => 'available', 'last_seen_at' => CarbonImmutable::now()])->save();
    $staff = User::factory()->staff(Role::BranchStaff, $this->kit->company->id)->create();
    $this->flow->assign($trip->refresh(), $this->spare->refresh(), $staff);

    $this->travel(91)->seconds();
    ($this->tick)();

    $trip = $this->trip->refresh();
    expect($trip->driver_id)->toBeNull()
        ->and($trip->assigned_by)->toBeNull()
        ->and($trip->alert_reason?->value)->toBe('driver_offline')
        ->and($this->spare->refresh()->status->value)->toBe('offline');
});

it('lets HQ assign a trip by hand', function () {
    $trip = $this->flow->withdraw($this->trip, WithdrawReason::Manual);
    $this->spare->forceFill(['status' => 'available', 'last_seen_at' => CarbonImmutable::now()])->save();
    $admin = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create();

    $trip = $this->flow->assign($trip->refresh(), $this->spare->refresh(), $admin);

    expect($trip->driver_id)->toBe($this->spare->id)
        ->and($trip->status->value)->toBe('assigned')
        ->and($this->order->refresh()->status)->toBe(OrderStatus::DriverAssigned)
        ->and(Trip::query()->count())->toBe(1);
});

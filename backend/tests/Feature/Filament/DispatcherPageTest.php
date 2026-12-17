<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Dispatch\Dispatcher as DispatchEngine;
use App\Domain\Dispatch\Enums\AlertReason;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Identity\Enums\Role;
use App\Filament\Pages\Dispatcher;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    Filament::setCurrentPanel('admin');
    $this->hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    $this->tick = fn () => app(DispatchEngine::class)->sweep(CarbonImmutable::now());

    // Another company with a branch, an online driver and a waiting trip.
    $other = Company::factory()->create();
    $this->otherBranch = Branch::factory()->for(Brand::factory()->for($other)->create(['slug' => 'other-brand']))
        ->at(24.7000, 46.7100, 5)->create(['slug' => 'other-branch'])->refresh();
    $this->otherDriver = Driver::factory()->for($other)->availableAt(24.7005, 46.7100)->create();
    $this->otherTrip = Trip::query()->create([
        'company_id' => $other->id, 'branch_id' => $this->otherBranch->id, 'status' => TripStatus::Pending,
        'dispatch_at' => CarbonImmutable::now(), 'search_radius_km' => 3,
    ]);
});

it('opens for the company HQ admin only', function () {
    $this->actingAs($this->hq)->get('/admin/dispatcher')->assertOk()->assertSee(__('dispatch_admin.dispatcher.title'));

    $this->actingAs($this->kit->manager($this->kit->north))->get('/admin/dispatcher')->assertForbidden();
    $this->actingAs($this->kit->northStaff)->get('/admin/dispatcher')->assertForbidden();

    $brandManager = User::factory()->staff(Role::BrandManager, $this->kit->company->id)->create();
    $brandManager->managedBrands()->attach($this->kit->brand);
    $this->actingAs($brandManager)->get('/admin/dispatcher')->assertForbidden();
});

it('renders the side panel with trips, alerts and actions', function () {
    $order = $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $trip = Trip::query()->withoutGlobalScopes()->where('branch_id', $this->kit->north->id)->sole();
    $trip->forceFill(['alerted_at' => CarbonImmutable::now(), 'alert_reason' => AlertReason::NoDriver])->save();

    $this->actingAs($this->hq)->get('/admin/dispatcher')
        ->assertOk()
        ->assertSee(__('dispatch_admin.dispatcher.trip', ['id' => $trip->id]))
        ->assertSee(__('dispatch_admin.dispatcher.alert_reasons.no_driver'))
        ->assertSee('#'.$order->code)
        ->assertSee(__('dispatch_admin.dispatcher.actions.assign'))
        ->assertDontSee(__('dispatch_admin.dispatcher.trip', ['id' => $this->otherTrip->id]));
});

it('feeds the map with the company branches, drivers and waiting orders only', function () {
    $driver = $this->kit->driver(24.7010, 46.7000, ['last_battery' => 76]);
    $driver->user->forceFill(['name' => 'Fahad'])->save();
    $offline = $this->kit->driver(24.7020, 46.7000, ['status' => 'offline', 'last_seen_at' => CarbonImmutable::now()->subHours(3)]);
    $order = $this->kit->deliveryOrder($this->kit->south);
    $assignedElsewhere = $this->kit->deliveryOrder($this->kit->north, overrides: ['driver_id' => $driver->user_id, 'status' => 'driver_assigned']);
    $alertedTrip = Trip::query()->create([
        'company_id' => $this->kit->company->id, 'branch_id' => $this->kit->south->id, 'status' => TripStatus::Pending,
        'dispatch_at' => CarbonImmutable::now(), 'search_radius_km' => 3,
        'alerted_at' => CarbonImmutable::now(), 'alert_reason' => AlertReason::NoDriver,
    ]);
    $order->forceFill(['trip_id' => $alertedTrip->id, 'trip_sequence' => 1])->save();

    $this->actingAs($this->hq);
    $data = Livewire::test(Dispatcher::class)->instance()->mapData();

    expect(collect($data['branches'])->pluck('id')->sort()->values()->all())->toBe([$this->kit->north->id, $this->kit->south->id])
        ->and(collect($data['drivers'])->pluck('id')->all())->toBe([$driver->id])
        ->and($data['drivers'][0])->toMatchArray([
            'name' => 'Fahad', 'status' => 'available', 'battery' => 76,
            'color' => Dispatcher::STATUS_COLORS['available'], 'lat' => 24.701, 'lng' => 46.7,
        ])
        ->and($data['drivers'][0]['last_seen'])->not->toBeNull()
        ->and(collect($data['orders'])->pluck('code')->all())->toBe([$order->code])
        ->and($data['orders'][0])->toMatchArray(['alerted' => true, 'trip_id' => $alertedTrip->id, 'lat' => 24.715])
        ->and(collect($data['orders'])->pluck('code'))->not->toContain($assignedElsewhere->code)
        ->and(collect($data['drivers'])->pluck('id'))->not->toContain($offline->id)->not->toContain($this->otherDriver->id);
});

it('pushes fresh map data on every poll', function () {
    $this->kit->driver();
    $this->actingAs($this->hq);

    Livewire::test(Dispatcher::class)
        ->call('refresh')
        ->assertDispatched('dispatcher-map', fn (string $event, array $params) => count($params['data']['drivers']) === 1);
});

it('lists available drivers nearest to the branch first', function () {
    $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $trip = Trip::query()->withoutGlobalScopes()->where('company_id', $this->kit->company->id)->sole();
    $far = $this->kit->driver(24.7400, 46.7000);
    $near = $this->kit->driver(24.7050, 46.7000);
    $busy = $this->kit->driver(24.7001, 46.7000, ['status' => 'on_trip']);

    $this->actingAs($this->hq);
    $options = Livewire::test(Dispatcher::class)->instance()->driverOptions(Trip::query()->with('branch')->findOrFail($trip->id));

    expect(array_keys($options))->toBe([$near->id, $far->id])
        ->and($options[$near->id])->toContain('0.6 km');
});

it('assigns a waiting trip to a driver by hand', function () {
    $order = $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)(); // no driver online: the trip waits
    $trip = Trip::query()->withoutGlobalScopes()->where('company_id', $this->kit->company->id)->sole();
    expect($trip->status)->toBe(TripStatus::Pending);
    $driver = $this->kit->driver(24.7100, 46.7000);

    $this->actingAs($this->hq);
    Livewire::test(Dispatcher::class)
        ->callAction(TestAction::make('assign')->arguments(['trip' => $trip->id]), data: ['driver_id' => $driver->id])
        ->assertHasNoActionErrors()
        ->assertNotified(__('dispatch_admin.dispatcher.actions.assigned', ['id' => $trip->id, 'name' => $driver->user->name]))
        ->assertDispatched('dispatcher-map');

    $trip->refresh();
    expect($trip->status)->toBe(TripStatus::Assigned)
        ->and($trip->driver_id)->toBe($driver->id)
        ->and($order->refresh()->driver_id)->toBe($driver->user_id)
        ->and(DriverOffer::query()->where('trip_id', $trip->id)->sole()->status)->toBe(OfferStatus::Accepted);
});

it('only offers available drivers in the assign form', function () {
    $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $trip = Trip::query()->withoutGlobalScopes()->where('company_id', $this->kit->company->id)->sole();
    $busy = $this->kit->driver(24.7100, 46.7000, ['status' => 'on_trip']);

    $this->actingAs($this->hq);
    Livewire::test(Dispatcher::class)
        ->callAction(TestAction::make('assign')->arguments(['trip' => $trip->id]), data: ['driver_id' => $busy->id])
        ->assertHasActionErrors(['driver_id']);

    expect($trip->refresh()->driver_id)->toBeNull();
});

it('reports a refused assignment instead of failing', function () {
    $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $trip = Trip::query()->withoutGlobalScopes()->where('company_id', $this->kit->company->id)->sole();
    $first = $this->kit->driver(24.7100, 46.7000);
    $second = $this->kit->driver(24.7200, 46.7000);

    $this->actingAs($this->hq);
    $page = Livewire::test(Dispatcher::class)->mountAction(TestAction::make('assign')->arguments(['trip' => $trip->id]));
    // Someone else assigns it while the form is open.
    app(TripFlow::class)->assign($trip->refresh(), $first, $this->hq);

    $page->setActionData(['driver_id' => $second->id])
        ->callMountedAction()
        ->assertNotified(__('dispatch_admin.dispatcher.actions.failed'));

    expect($trip->refresh()->driver_id)->toBe($first->id)
        ->and($second->refresh()->status->value)->toBe('available');
});

it('cancels the pending offer', function () {
    $driver = $this->kit->driver();
    $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $trip = Trip::query()->withoutGlobalScopes()->where('company_id', $this->kit->company->id)->sole();
    $offer = DriverOffer::query()->where('trip_id', $trip->id)->sole();
    expect($trip->status)->toBe(TripStatus::Offering)->and($offer->driver_id)->toBe($driver->id);

    $this->actingAs($this->hq);
    Livewire::test(Dispatcher::class)
        ->callAction(TestAction::make('cancelOffer')->arguments(['trip' => $trip->id]))
        ->assertNotified(__('dispatch_admin.dispatcher.actions.offer_cancelled', ['id' => $trip->id]));

    expect($trip->refresh()->status)->toBe(TripStatus::Pending)
        ->and($offer->refresh()->status)->toBe(OfferStatus::Withdrawn);
});

it('re-dispatches a trip away from its driver', function () {
    $driver = $this->kit->driver();
    $order = $this->kit->deliveryOrder($this->kit->north);
    ($this->tick)();
    $trip = app(TripFlow::class)->accept($driver, DriverOffer::query()->where('status', OfferStatus::Pending)->sole());
    expect($trip->status)->toBe(TripStatus::Assigned);

    $this->actingAs($this->hq);
    Livewire::test(Dispatcher::class)
        ->callAction(TestAction::make('redispatch')->arguments(['trip' => $trip->id]))
        ->assertNotified(__('dispatch_admin.dispatcher.actions.redispatched', ['id' => $trip->id]));

    $trip->refresh();
    expect($trip->status)->toBe(TripStatus::Pending)
        ->and($trip->driver_id)->toBeNull()
        ->and($trip->alerted_at)->toBeNull()
        ->and($order->refresh()->driver_id)->toBeNull()
        ->and($driver->refresh()->status->value)->toBe('available');
});

it('never touches another company\'s trip', function () {
    $driver = $this->kit->driver();
    $this->actingAs($this->hq);

    // Tenant scoping hides the trip, so the action cannot load it.
    expect(Trip::query()->find($this->otherTrip->id))->toBeNull();
    try {
        Livewire::test(Dispatcher::class)
            ->callAction(TestAction::make('assign')->arguments(['trip' => $this->otherTrip->id]), data: ['driver_id' => $driver->id]);
    } catch (Throwable) {
        // Not found: the action is refused.
    }

    expect($this->otherTrip->refresh()->status)->toBe(TripStatus::Pending)
        ->and($this->otherTrip->driver_id)->toBeNull()
        ->and($driver->refresh()->status->value)->toBe('available');
});

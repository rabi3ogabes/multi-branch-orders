<?php

use App\Domain\Analytics\PrepTime\PrepHistory;
use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\DriverCashEntry;
use App\Domain\Drivers\Models\DriverEarning;
use App\Domain\Identity\Enums\Role;
use App\Domain\Notifications\Customer\CustomerOrderMessages;
use App\Domain\Orders\Board\ManualStatus;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Orders\Models\OrderItem;
use App\Filament\Widgets\BranchOrdersBoard;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    Filament::setCurrentPanel('admin');
    $this->kit = OrderKit::build();
    $this->manager = $this->kit->manager($this->kit->north);
    $this->actingAs($this->manager);

    $this->open = fn (Order $order) => Livewire::test(BranchOrdersBoard::class)->call('openOrder', $order->id);
    $this->set = fn (Order $order, string $to, ?string $reason = null, ?User $by = null): Order => app(ManualStatus::class)
        ->set($order, $by ?? $this->manager, $order->refresh()->status->value, $to, $reason);
    $this->can = fn (Order $order): array => array_values(array_column(array_filter(
        app(ManualStatus::class)->options($order->refresh(), $this->manager)['steps'],
        fn (array $step): bool => $step['can'],
    ), 'to'));
    /** An order this driver carries, at the given point of the trip. */
    $this->carried = function (OrderStatus $status = OrderStatus::OnTheWay, array $overrides = []): array {
        $driver = $this->kit->driver();
        $order = $this->kit->deliveryOrder($this->kit->north, overrides: $overrides);
        app(TripFlow::class)->assignOrder($order, $driver, $this->manager);
        if ($status->hasLeftBranch()) {
            ($this->set)($order, 'on_the_way');
        }

        return [$order->refresh(), $driver->refresh(), Trip::query()->findOrFail($order->trip_id)];
    };
});

it('lets a manager press an order and set any later status, once, from the side panel', function () {
    $order = $this->kit->order($this->kit->north, ['type' => 'pickup', 'status' => 'pending_acceptance', 'pending_since' => now()]);

    $board = ($this->open)($order);
    $manual = $board->viewData('sheet')['manual'];
    expect(array_column($manual['steps'], 'state', 'to'))->toBe([
        'pending_acceptance' => 'now', 'accepted' => 'ahead', 'preparing' => 'ahead', 'ready' => 'ahead', 'delivered' => 'ahead',
    ])->and(($this->can)($order))->toBe(['accepted', 'preparing', 'ready', 'delivered']);
    $board->assertSee('Change status')->assertSee('From “New” to “Ready”')->assertSee('Handed to the customer');

    $board->call('setStatus', 'ready', 'pending_acceptance')->assertNotified('Order '.$order->code.' is now: Ready');

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Ready)
        ->and($order->accepted_at)->not->toBeNull()
        ->and($order->ready_actual_at)->not->toBeNull()
        ->and($order->actual_prep_min)->toBeNull('nobody saw the real prep time');

    $event = OrderEvent::query()->where('order_id', $order->id)->sole();
    expect($event->only(['type', 'from_status', 'to_status', 'actor_id']))
        ->toBe(['type' => 'status', 'from_status' => 'pending_acceptance', 'to_status' => 'ready', 'actor_id' => $this->manager->id])
        ->and($event->meta)->toMatchArray(['manual' => true]);
    $board->assertSee($this->manager->name.' (manager)');
});

it('is for managers: HQ, the brand and the branch, never its staff or another branch', function () {
    $order = $this->kit->deliveryOrder($this->kit->north, overrides: ['status' => 'preparing']);
    $manual = app(ManualStatus::class);

    foreach ([$this->kit->northStaff, $this->kit->manager($this->kit->south), $this->kit->customer] as $other) {
        $this->actingAs($other);
        expect($manual->options($order, $other))->toBeNull()
            ->and(fn () => $manual->set($order, $other, 'preparing', 'ready'))->toThrow(AuthorizationException::class);
    }
    expect($order->refresh()->status)->toBe(OrderStatus::Preparing);

    $hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    $this->actingAs($hq);
    Livewire::test(BranchOrdersBoard::class, ['branchId' => $this->kit->north->id])
        ->call('openOrder', $order->id)
        ->call('setStatus', 'ready', 'preparing');
    expect($order->refresh()->status)->toBe(OrderStatus::Ready);
});

it('takes a wrong press in the kitchen back, without a message to the customer', function () {
    $order = $this->kit->order($this->kit->north, ['type' => 'pickup', 'status' => 'preparing', 'accepted_at' => now()->subMinutes(8)]);
    ($this->set)($order, 'ready');
    expect($order->refresh()->actual_prep_min)->toBe(8);

    ($this->set)($order, 'preparing');
    expect($order->refresh())
        ->status->toBe(OrderStatus::Preparing)
        ->ready_actual_at->toBeNull()
        ->actual_prep_min->toBeNull()
        ->and($order->accepted_at)->not->toBeNull();

    $messages = app(CustomerOrderMessages::class);
    expect($messages->updateFor($order, OrderStatus::Arrived, OrderStatus::OnTheWay))->toBeNull()
        ->and($messages->updateFor($order, OrderStatus::Preparing, OrderStatus::Ready))->toBe(OrderStatus::Ready)
        ->and($messages->updateFor($order, OrderStatus::PendingAcceptance, OrderStatus::Preparing))->toBe(OrderStatus::Accepted)
        ->and($messages->updateFor($order, OrderStatus::Accepted, OrderStatus::Preparing))->toBeNull();
});

it('leaves an order that moved on meanwhile, and every finished order, as it is', function () {
    $order = $this->kit->deliveryOrder($this->kit->north, overrides: ['status' => 'accepted']);
    $board = ($this->open)($order);
    $order->forceFill(['status' => 'preparing'])->save();

    $board->call('setStatus', 'delivered', 'accepted')->assertNotified('Order '.$order->code.' has already moved on');
    expect($order->refresh()->status)->toBe(OrderStatus::Preparing);

    foreach (['delivered', 'rejected', 'cancelled_by_customer', 'cancelled_by_branch', 'failed_delivery', 'refunded'] as $final) {
        $done = $this->kit->deliveryOrder($this->kit->north, overrides: ['status' => $final]);
        ($this->open)($done)->assertSee('This order is finished')->call('setStatus', 'preparing', $final);
        expect($done->refresh()->status->value)->toBe($final);
    }

    // Dispatch's own steps and refunds are never set by hand.
    foreach (['driver_assigned', 'driver_at_branch', 'picked_up', 'pending_acceptance', 'refunded', 'nonsense'] as $to) {
        $board->call('setStatus', $to, 'preparing');
    }
    expect($order->refresh()->status)->toBe(OrderStatus::Preparing);
});

it('closes an order its driver never closed: cash, pay and the driver are settled', function () {
    [$order, $driver, $trip] = ($this->carried)();
    expect($trip->status)->toBe(TripStatus::PickedUp)->and($trip->picked_up_at)->not->toBeNull()
        ->and($driver->status)->toBe(DriverStatus::OnTrip)
        ->and(($this->can)($order))->toBe(['arrived', 'delivered']);

    ($this->open)($order)
        ->assertSee('SAR 64.00 in cash is added to what '.$driver->user->name.' hands in.')
        ->assertSee('This can’t be undone.')
        ->call('setStatus', 'delivered', 'on_the_way')
        ->assertNotified('Order '.$order->code.' is now: Delivered');

    expect($order->refresh()->status)->toBe(OrderStatus::Delivered)
        ->and($order->payment_status->value)->toBe('paid')
        ->and($order->cash_collected)->toBe(6400)
        ->and($trip->refresh()->status)->toBe(TripStatus::Completed)
        ->and($driver->refresh()->status)->toBe(DriverStatus::Available)
        ->and($driver->cash_in_hand)->toBe(6400)
        ->and(DriverCashEntry::query()->where('order_id', $order->id)->count())->toBe(1)
        ->and(DriverEarning::query()->where('trip_id', $trip->id)->exists())->toBeTrue();
});

it('moves between “on the way” and “at the customer”, or marks it not delivered with a reason', function () {
    [$order, $driver, $trip] = ($this->carried)();

    ($this->set)($order, 'arrived');
    expect($order->refresh()->arrived_at)->not->toBeNull();
    ($this->set)($order, 'on_the_way');
    expect($order->refresh())->status->toBe(OrderStatus::OnTheWay)->arrived_at->toBeNull();

    $board = ($this->open)($order)->assertSee('Delivery failed')->assertSee('Wrong address');
    $board->call('setStatus', 'failed_delivery', 'on_the_way')->assertNotified();
    expect($order->refresh()->status)->toBe(OrderStatus::OnTheWay);

    $board->call('setStatus', 'failed_delivery', 'on_the_way', 'wrong_address');
    expect($order->refresh())->status->toBe(OrderStatus::FailedDelivery)->failed_reason->toBe('wrong_address')
        ->and($trip->refresh()->status)->toBe(TripStatus::Completed)
        ->and($driver->refresh()->status)->toBe(DriverStatus::Available)
        ->and($driver->cash_in_hand)->toBe(0);
});

it('lets an order leave without a driver from the app, and stops looking for one', function () {
    $order = $this->kit->deliveryOrder($this->kit->north);
    app(Dispatcher::class)->sweep();
    $trip = Trip::query()->findOrFail($order->refresh()->trip_id);
    expect($trip->driver_id)->toBeNull();

    ($this->open)($order)->assertSee('we stop looking for one')->call('setStatus', 'on_the_way', 'ready');
    expect($order->refresh())->status->toBe(OrderStatus::OnTheWay)->trip_id->toBeNull()->driver_id->toBeNull()
        ->and($trip->refresh()->status)->toBe(TripStatus::Cancelled);

    app(Dispatcher::class)->sweep();
    ($this->set)($order, 'delivered');
    expect($order->refresh())->status->toBe(OrderStatus::Delivered)->trip_id->toBeNull()
        ->and($order->payment_status->value)->toBe('paid');
});

it('sends every order of the trip off together, once all of them are ready', function () {
    [$first, $driver, $trip] = ($this->carried)(OrderStatus::DriverAssigned);
    $second = $this->kit->deliveryOrder($this->kit->north, 24.7160, 46.7001, ['status' => 'preparing', 'ready_actual_at' => null]);
    app(TripFlow::class)->addOrder($trip, $second);

    expect(($this->can)($first))->toBe(['accepted', 'preparing']);
    ($this->open)($first)
        ->assertSee('Not yet: '.$second->code.' on the same trip still in the kitchen.')
        ->call('setStatus', 'on_the_way', 'driver_assigned');
    expect($first->refresh()->status)->toBe(OrderStatus::DriverAssigned)
        ->and($trip->refresh()->status)->toBe(TripStatus::Assigned);

    ($this->set)($second, 'ready');
    expect($second->refresh()->status)->toBe(OrderStatus::DriverAssigned, 'ready food goes to the driver already on the trip');

    ($this->open)($first)->assertSee('Also leaving on this trip: '.$second->code.'.');
    ($this->set)($first, 'delivered');
    expect($first->refresh()->status)->toBe(OrderStatus::Delivered)
        ->and($second->refresh()->status)->toBe(OrderStatus::OnTheWay)
        ->and($trip->refresh()->status)->toBe(TripStatus::PickedUp)
        ->and($driver->refresh()->status)->toBe(DriverStatus::OnTrip);

    ($this->set)($second, 'delivered');
    expect($trip->refresh()->status)->toBe(TripStatus::Completed)
        ->and($driver->refresh()->cash_in_hand)->toBe(12800);
});

it('puts food back in the kitchen while its driver waits, and cancels freeing the driver', function () {
    [$order, $driver, $trip] = ($this->carried)(OrderStatus::DriverAssigned);
    expect($order->status)->toBe(OrderStatus::DriverAssigned);

    ($this->set)($order, 'preparing');
    expect($order->refresh()->status)->toBe(OrderStatus::Preparing)
        ->and($order->trip_id)->toBe($trip->id)
        ->and($driver->refresh()->status)->toBe(DriverStatus::OnTrip);
    ($this->set)($order, 'ready');
    expect($order->refresh()->status)->toBe(OrderStatus::DriverAssigned);

    ($this->open)($order)
        ->assertSee($driver->user->name.' is told and can take other orders.')
        ->call('setStatus', 'cancelled_by_branch', 'driver_assigned', 'customer_unreachable');
    expect($order->refresh())->status->toBe(OrderStatus::CancelledByBranch)->cancel_reason->toBe('customer_unreachable')
        ->and($trip->refresh()->status)->toBe(TripStatus::Cancelled)
        ->and($driver->refresh()->status)->toBe(DriverStatus::Available);
});

it('teaches the prep-time model nothing from an order set past “ready” by hand', function () {
    $samples = fn (): int => count(app(PrepHistory::class)->samples($this->kit->north, CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDay()));
    foreach (['skipped' => 'delivered', 'cooked' => 'ready'] as $to) {
        $order = $this->kit->order($this->kit->north, ['type' => 'pickup', 'status' => 'preparing', 'accepted_at' => now()->subMinutes(9), 'ready_at' => now()->subMinutes(2)]);
        OrderItem::query()->create([
            'order_id' => $order->id, 'name_en' => 'Burger', 'name_ar' => 'برجر', 'unit_price' => 5000,
            'options_total' => 0, 'quantity' => 1, 'line_total' => 5000, 'prep_minutes' => 10,
        ]);
        ($this->set)($order, $to);
        expect($order->refresh()->ready_actual_at)->not->toBeNull()
            ->and($samples())->toBe($to === 'delivered' ? 0 : 1);
    }
});

it('speaks Arabic', function () {
    [$order, $driver] = ($this->carried)();
    app()->setLocale('ar');

    ($this->open)($order)
        ->assertSee('حالة الطلب')
        ->assertSee('من «في الطريق» إلى «تم التوصيل»')
        ->assertSee('يُضاف مبلغ SAR 64.00 نقداً إلى ما يسلّمه '.$driver->user->name)
        ->assertSee('تعذّر التوصيل')
        ->call('setStatus', 'delivered', 'on_the_way')
        ->assertNotified('حالة الطلب '.$order->code.' الآن: تم التوصيل');
});

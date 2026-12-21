<?php

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Filament\Pages\DriveThruWindow;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
    Filament::setCurrentPanel('admin');
    $this->kit = OrderKit::build();
    $this->kit->south->update(['drive_thru' => true, 'drive_thru_lanes' => [['en' => 'Lane 1', 'ar' => 'المسار 1'], ['en' => 'Lane 2', 'ar' => 'المسار 2']]]);
    $this->manager = $this->kit->manager($this->kit->south);
    $this->car = fn (string $status, array $overrides = []) => $this->kit->order($this->kit->south, [
        'type' => 'drive_thru', 'status' => $status,
        'vehicle' => ['plate' => '123456', 'color' => 'White', 'make' => 'Land Cruiser'],
        ...$overrides,
    ]);
});

it('lists the cars at the window, close by, on the way and ordered, in that order', function () {
    $now = CarbonImmutable::now();
    $atWindow = ($this->car)('ready', ['customer_arrived_at' => $now->subMinutes(3), 'lane' => 2]);
    $close = ($this->car)('preparing', ['vehicle' => ['plate' => '777', 'color' => 'Silver', 'make' => null], 'customer_distance_m' => 800, 'customer_located_at' => $now]);
    $far = ($this->car)('accepted', ['vehicle' => ['plate' => '888', 'color' => 'Black'], 'customer_on_way_at' => $now, 'customer_distance_m' => 3200, 'customer_located_at' => $now]);
    $ordered = ($this->car)('accepted', ['vehicle' => ['plate' => '999', 'color' => 'Red']]);
    ($this->car)('delivered');
    $this->kit->order($this->kit->south, ['type' => 'pickup', 'status' => 'ready']);

    $this->actingAs($this->manager);
    $page = Livewire::test(DriveThruWindow::class)
        ->assertOk()
        ->assertSee('123456')
        ->assertSee('Lane 2')
        ->assertSee('White Land Cruiser')
        ->assertSee('Waiting 3 min')
        ->assertSee('800 m away')
        ->assertSee('3.2 km away')
        ->assertSee('Hand to car')
        ->assertSee('Bag ready');

    $sections = $page->instance()->sections();
    expect(array_column($sections['window'], 'id'))->toBe([$atWindow->id])
        ->and(array_column($sections['close'], 'id'))->toBe([$close->id])
        ->and(array_column($sections['coming'], 'id'))->toBe([$far->id])
        ->and(array_column($sections['ordered'], 'id'))->toBe([$ordered->id]);
});

it('marks a bag ready and hands it to the car', function () {
    $atWindow = ($this->car)('ready', ['customer_arrived_at' => CarbonImmutable::now(), 'lane' => 1]);
    $cooking = ($this->car)('preparing');

    $this->actingAs($this->manager);
    Livewire::test(DriveThruWindow::class)
        ->call('markReady', $cooking->id)
        ->call('handOver', $atWindow->id)
        ->assertNotified();

    expect($cooking->refresh()->status)->toBe(OrderStatus::Ready)
        ->and($atWindow->refresh()->status)->toBe(OrderStatus::Delivered);

    // Nothing happens to an order that is not an open drive-thru order of this branch.
    $other = $this->kit->order($this->kit->north, ['type' => 'drive_thru', 'status' => 'ready']);
    Livewire::test(DriveThruWindow::class)->call('handOver', $other->id);
    expect($other->refresh()->status)->toBe(OrderStatus::Ready);
});

it('chimes when a new car pulls in', function () {
    $this->actingAs($this->manager);
    $page = Livewire::test(DriveThruWindow::class);
    $page->call('refreshWindow')->assertNotDispatched('drive-thru-chime');

    ($this->car)('preparing', ['customer_arrived_at' => CarbonImmutable::now(), 'lane' => 1]);
    $page->call('refreshWindow')->assertDispatched('drive-thru-chime');
});

it('is for managers of a drive-thru branch, not kitchen staff', function () {
    $this->actingAs($this->kit->southStaff);
    expect(DriveThruWindow::canAccess())->toBeFalse();

    $this->actingAs($this->kit->manager($this->kit->north));
    Livewire::test(DriveThruWindow::class)->assertSee('No branch you work with offers drive-thru yet.');

    $this->actingAs($this->manager);
    expect(DriveThruWindow::canAccess())->toBeTrue();
});

it('reads in Arabic', function () {
    app()->setLocale('ar');
    ($this->car)('ready', ['customer_arrived_at' => CarbonImmutable::now(), 'lane' => 1]);

    $this->actingAs($this->manager);
    Livewire::test(DriveThruWindow::class)
        ->assertSee('أبيض Land Cruiser')
        ->assertSee('المسار 1')
        ->assertSee('سلّم للسيارة');

    expect(Order::query()->count())->toBe(1);
});

it('marks a car kept waiting and shows today at the window', function () {
    $now = CarbonImmutable::now();
    ($this->car)('ready', ['customer_arrived_at' => $now->subMinutes(7), 'lane' => 1]);
    ($this->car)('delivered', ['customer_arrived_at' => $now->subMinutes(30), 'delivered_at' => $now->subMinutes(28)]);
    ($this->car)('delivered', ['customer_arrived_at' => $now->subMinutes(20), 'delivered_at' => $now->subMinutes(19)]);
    ($this->car)('delivered', ['delivered_at' => $now->subMinutes(5)]);
    ($this->car)('delivered', ['customer_arrived_at' => $now->subDays(1)->subMinutes(5), 'delivered_at' => $now->subDays(1)]);

    $this->actingAs($this->manager);
    $page = Livewire::test(DriveThruWindow::class)
        ->assertSee('Served today')
        ->assertSee('1 min 30 s');

    expect($page->instance()->sections()['window'][0]['late'])->toBeTrue()
        ->and($page->instance()->today())->toBe(['served' => 3, 'average_wait' => '1 min 30 s', 'slow' => false]);
});

it('lays the window out lane by lane, with free lanes and cars without a lane', function () {
    $now = CarbonImmutable::now();
    $inLaneTwo = ($this->car)('ready', ['customer_arrived_at' => $now->subMinutes(2), 'lane' => 2]);
    ($this->car)('preparing', ['vehicle' => ['plate' => '4321'], 'customer_arrived_at' => $now->subMinute()]);

    $this->actingAs($this->manager);
    $page = Livewire::test(DriveThruWindow::class)
        ->assertSeeInOrder(['Lane 1', 'Free', 'Lane 2', '1 car', '123456', 'Lane not set', '4321'])
        ->assertSee('Target 5 min')
        ->assertSee('QATAR');

    expect($page->instance()->lanes())->toBe(['Lane 1', 'Lane 2'])
        ->and($page->instance()->sections()['window'][0])->toMatchArray(['id' => $inLaneTwo->id, 'lane_number' => 2])
        ->and($page->instance()->sections()['window'][0]['wait_share'])->toBe(0.4);
});

it('fills the wait bar up to the limit and no further', function () {
    ($this->car)('ready', ['customer_arrived_at' => CarbonImmutable::now()->subMinutes(12), 'lane' => 1]);

    $this->actingAs($this->manager);
    $page = Livewire::test(DriveThruWindow::class)->assertSee('width: 100%', false);

    expect($page->instance()->sections()['window'][0]['wait_share'])->toBe(1.0);
});

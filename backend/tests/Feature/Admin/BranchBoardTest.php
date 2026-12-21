<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Board\BoardSnapshot;
use App\Domain\Orders\Board\BranchBoard;
use App\Domain\Orders\Board\OrderMoves;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Orders\Models\OrderItem;
use App\Filament\Pages\BranchDashboard;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\BranchOrdersBoard;
use App\Filament\Widgets\TodayStats;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\World;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
    Filament::setCurrentPanel('admin');
    $this->world = World::build();

    $this->order = function (string $branch, string $status, array $extra = []): Order {
        $b = $this->world->branches[$branch];
        $order = Order::query()->create([
            'code' => Order::newCode(), 'company_id' => $b->company_id, 'brand_id' => $b->brand_id, 'branch_id' => $b->id, 'original_branch_id' => $b->id,
            'customer_id' => Customer::for($this->world->customer)->id, 'type' => 'delivery', 'status' => $status,
            'subtotal' => 4200, 'total' => 4200, 'currency' => 'QAR', 'payment_method' => 'cash', 'payment_status' => 'pending',
            'predicted_prep_min' => 10, 'quoted_eta_min' => 30, 'promised_at' => CarbonImmutable::now()->addMinutes(30),
            'idempotency_key' => 'board-'.Str::random(10), 'request_hash' => 'x',
            ...$extra,
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id, 'name_en' => 'Classic Burger', 'name_ar' => 'برجر كلاسيك',
            'unit_price' => 2100, 'options_total' => 0, 'quantity' => 2, 'line_total' => 4200, 'prep_minutes' => 10,
        ]);

        return $order;
    };

    $this->codes = fn (BoardSnapshot $board, string $group): array => array_column($board->groups[$group], 'code');
});

it('gives a branch manager their own branch\'s board as the dashboard', function () {
    $mine = ($this->order)('a1', 'preparing');
    $theirs = ($this->order)('a2', 'preparing');

    $this->actingAs($this->world->branchManager);
    expect((new Dashboard)->getWidgets())->toBe([BranchOrdersBoard::class]);

    $this->get('/admin')
        ->assertOk()
        ->assertSee($this->world->branches['a1']->name_en)
        ->assertSee($mine->code)
        ->assertDontSee($theirs->code);

    // HQ keeps the company dashboard, without the branch board.
    $this->actingAs($this->world->hq);
    $widgets = (new Dashboard)->getWidgets();
    expect($widgets)->not->toContain(BranchOrdersBoard::class)->toContain(TodayStats::class);
});

it('shows only the manager\'s branch, each order in its status group', function () {
    $orders = [];
    foreach (['placed', 'pending_acceptance', 'accepted', 'preparing', 'ready', 'driver_assigned', 'on_the_way', 'delivered', 'rejected', 'cancelled_by_customer'] as $status) {
        $orders[$status] = ($this->order)('a1', $status, match ($status) {
            'delivered' => ['delivered_at' => CarbonImmutable::now()->subMinutes(5)],
            'rejected', 'cancelled_by_customer' => ['cancelled_at' => CarbonImmutable::now()->subMinutes(5)],
            default => [],
        });
    }
    $elsewhere = ($this->order)('a2', 'preparing');
    $otherCompany = ($this->order)('x1', 'preparing');

    $this->actingAs($this->world->branchManager);
    $component = Livewire::test(BranchOrdersBoard::class)->assertSet('branchId', $this->world->branches['a1']->id);
    /** @var BoardSnapshot $board */
    $board = $component->viewData('board');

    expect(($this->codes)($board, 'new'))->toEqualCanonicalizing([$orders['placed']->code, $orders['pending_acceptance']->code])
        ->and(($this->codes)($board, 'accepted'))->toBe([$orders['accepted']->code])
        ->and(($this->codes)($board, 'preparing'))->toBe([$orders['preparing']->code])
        ->and(($this->codes)($board, 'ready'))->toEqualCanonicalizing([$orders['ready']->code, $orders['driver_assigned']->code])
        ->and(($this->codes)($board, 'out'))->toBe([$orders['on_the_way']->code])
        ->and(($this->codes)($board, 'delivered'))->toBe([$orders['delivered']->code])
        ->and(($this->codes)($board, 'cancelled'))->toEqualCanonicalizing([$orders['rejected']->code, $orders['cancelled_by_customer']->code])
        ->and($board->live)->toBe(7)
        ->and($board->waiting)->toBe(2)
        ->and($board->delivered)->toBe(1)
        ->and($board->cancelled)->toBe(2)
        ->and($board->ordersToday)->toBe(10);

    $component->assertSee($orders['preparing']->code)
        ->assertDontSee($elsewhere->code)
        ->assertDontSee($otherCompany->code);

    // The manager cannot look at another branch, even by its id.
    $component->set('branchId', $this->world->branches['a2']->id)
        ->assertSet('branchId', $this->world->branches['a1']->id)
        ->assertDontSee($elsewhere->code);
});

it('flags late orders, counts how long each has been in its status and narrows by type', function () {
    $late = ($this->order)('a1', 'preparing', ['promised_at' => CarbonImmutable::now()->subMinutes(4)]);
    $waiting = ($this->order)('a1', 'pending_acceptance', ['pending_since' => CarbonImmutable::now()->subMinutes(5)]);
    $fresh = ($this->order)('a1', 'accepted', ['type' => 'pickup']);
    OrderEvent::query()->create(['order_id' => $late->id, 'type' => 'status', 'from_status' => 'accepted', 'to_status' => 'preparing', 'actor_type' => 'staff', 'created_at' => CarbonImmutable::now()->subMinutes(12)]);
    OrderEvent::query()->create(['order_id' => $fresh->id, 'type' => 'status', 'from_status' => 'pending_acceptance', 'to_status' => 'accepted', 'actor_type' => 'staff', 'created_at' => CarbonImmutable::now()->subSeconds(40)]);

    $board = app(BranchBoard::class)->build($this->world->branches['a1']);
    $card = fn (Order $order): array => collect($board->groups)->flatten(1)->firstWhere('id', $order->id);

    expect($card($late)['late'])->toBeTrue()
        ->and($card($late)['since'])->toBe('12 min')
        ->and($card($waiting)['late'])->toBeTrue()
        ->and($card($fresh)['late'])->toBeFalse()
        ->and($card($fresh)['since'])->toBe('40 s')
        ->and($board->late)->toBe(2)
        ->and(array_column($board->lateCards(), 'id'))->toBe([$late->id, $waiting->id]);

    $pickupOnly = app(BranchBoard::class)->build($this->world->branches['a1'], 'pickup');
    expect(collect($pickupOnly->groups)->flatten(1)->pluck('id')->all())->toBe([$fresh->id])
        // Today's numbers stay the branch's, whatever the filter.
        ->and($pickupOnly->live)->toBe(3);
});

it('lets HQ pick any branch of the company, and only theirs', function () {
    $a2 = ($this->order)('a2', 'ready');
    $b1 = ($this->order)('b1', 'preparing');
    $x1 = ($this->order)('x1', 'preparing');

    $this->actingAs($this->world->hq);
    expect(BranchDashboard::shouldRegisterNavigation())->toBeTrue();

    $component = Livewire::test(BranchOrdersBoard::class)
        ->set('branchId', $this->world->branches['b1']->id)
        ->assertSet('branchId', $this->world->branches['b1']->id)
        ->assertSee($b1->code)
        ->assertDontSee($a2->code)
        ->set('branchId', $this->world->branches['a2']->id)
        ->assertSee($a2->code)
        ->assertDontSee($b1->code);

    // Another company's branch is out of reach.
    $component->set('branchId', $this->world->branches['x1']->id)
        ->assertNotSet('branchId', $this->world->branches['x1']->id)
        ->assertDontSee($x1->code);

    $this->get(BranchDashboard::getUrl(['branch' => $this->world->branches['b1']->id]))
        ->assertOk()
        ->assertSee($this->world->branches['b1']->name_en)
        ->assertSee($b1->code);
});

it('lets a brand manager switch between their brand\'s branches only', function () {
    $a2 = ($this->order)('a2', 'preparing');
    $b1 = ($this->order)('b1', 'preparing');

    $this->actingAs($this->world->brandManager);
    $branches = Livewire::test(BranchOrdersBoard::class)->instance()->branches();

    expect(array_keys(array_replace(...array_values($branches))))
        ->toEqualCanonicalizing([$this->world->branches['a1']->id, $this->world->branches['a2']->id]);

    Livewire::test(BranchOrdersBoard::class)
        ->set('branchId', $this->world->branches['a2']->id)
        ->assertSee($a2->code)
        ->set('branchId', $this->world->branches['b1']->id)
        ->assertDontSee($b1->code);
});

it('opens an order\'s sheet with its items and steps, never another branch\'s', function () {
    $order = ($this->order)('a1', 'preparing', ['notes' => 'No onions please']);
    OrderEvent::query()->create(['order_id' => $order->id, 'type' => 'status', 'from_status' => 'pending_acceptance', 'to_status' => 'accepted', 'actor_type' => 'staff', 'created_at' => CarbonImmutable::now()->subMinutes(6)]);
    $other = ($this->order)('a2', 'preparing');

    $this->actingAs($this->world->branchManager);

    Livewire::test(BranchOrdersBoard::class)
        ->call('openOrder', $order->id)
        ->assertSet('openOrderId', $order->id)
        ->assertDispatched('open-modal', id: 'branch-board-order')
        ->assertSee('Classic Burger')
        ->assertSee('No onions please')
        ->assertSee(__('orders.status.accepted'))
        ->call('openOrder', $other->id)
        ->assertSet('openOrderId', $order->id);
});

it('keeps the filter and type to known values', function () {
    $this->actingAs($this->world->branchManager);

    Livewire::test(BranchOrdersBoard::class)
        ->call('setFilter', 'preparing')->assertSet('filter', 'preparing')
        ->call('setFilter', 'late')->assertSet('filter', 'late')
        ->call('setFilter', 'nonsense')->assertSet('filter', 'board')
        ->call('setType', 'drive_thru')->assertSet('type', 'drive_thru')
        ->call('setType', 'boat')->assertSet('type', 'all');
});

it('reads the board in Arabic', function () {
    ($this->order)('a1', 'preparing');
    app()->setLocale('ar');
    $this->actingAs($this->world->branchManager);

    Livewire::test(BranchOrdersBoard::class)
        ->assertSee('قيد التحضير')
        ->assertSee('طلبات اليوم');
});

it('lets the branch accept a new order with its prep time, then move it to handed over', function () {
    $order = ($this->order)('a1', 'pending_acceptance', ['type' => 'pickup', 'promised_at' => null]);

    $this->actingAs($this->world->branchManager);
    $board = Livewire::test(BranchOrdersBoard::class)->call('openOrder', $order->id);

    $moves = $board->viewData('sheet')['actions'];
    expect($moves['can'])->toBeTrue()
        ->and($moves['accept'])->toBe(['default' => 10, 'choices' => OrderMoves::PREP_CHOICES])
        ->and($moves['reject'])->toBe(OrderMoves::REJECT_REASONS)
        ->and($moves['next'])->toBeNull()
        ->and($moves['cancel'])->toBeNull();
    $board->assertSee('Accept · 10 min')->assertSee('Reject');

    $board->call('moveOrder', 'accepted', null, 25)->assertNotified('Order '.$order->code.' accepted');
    expect($order->refresh()->status->value)->toBe('accepted')
        ->and(OrderEvent::query()->where('order_id', $order->id)->where('to_status', 'accepted')->sole())
        ->actor_id->toBe($this->world->branchManager->id)
        ->meta->toBe(['prep_minutes' => 25]);

    foreach ([['preparing', 'Start preparing'], ['ready', 'Mark ready'], ['delivered', 'Handed to the customer']] as [$to, $label]) {
        $next = $board->viewData('sheet')['actions']['next'];
        expect($next['to'])->toBe($to)->and($next['label'])->toBe($label);
        $board->call('moveOrder', $to);
        expect($order->refresh()->status->value)->toBe($to);
    }

    $done = $board->viewData('sheet')['actions'];
    expect($done['next'])->toBeNull()->and($done['cancel'])->toBeNull()->and($done['accept'])->toBeNull();
});

it('rejects or cancels only with a reason from the list', function () {
    $new = ($this->order)('a1', 'pending_acceptance');
    $cooking = ($this->order)('a1', 'preparing');

    $this->actingAs($this->world->branchManager);
    $board = Livewire::test(BranchOrdersBoard::class)->call('openOrder', $new->id);

    $board->call('moveOrder', 'rejected')->assertNotified();
    $board->call('moveOrder', 'rejected', 'because')->assertNotified();
    expect($new->refresh()->status->value)->toBe('pending_acceptance');

    $board->call('moveOrder', 'rejected', 'too_busy')->assertNotified('Order '.$new->code.' rejected');
    expect($new->refresh())->status->value->toBe('rejected')->cancel_reason->toBe('too_busy');

    $board->call('openOrder', $cooking->id);
    $moves = $board->viewData('sheet')['actions'];
    expect($moves['cancel'])->toBe(OrderMoves::CANCEL_REASONS)->and($moves['reject'])->toBeNull();

    $board->call('moveOrder', 'cancelled_by_branch', 'customer_unreachable');
    expect($cooking->refresh())->status->value->toBe('cancelled_by_branch')->cancel_reason->toBe('customer_unreachable');
});

it('leaves delivery steps to the driver and says so', function () {
    $ready = ($this->order)('a1', 'ready');

    $this->actingAs($this->world->branchManager);
    $board = Livewire::test(BranchOrdersBoard::class)->call('openOrder', $ready->id);
    $moves = $board->viewData('sheet')['actions'];

    expect($moves['next'])->toBeNull()
        ->and($moves['waiting'])->toBe('Ready. Waiting for a driver to be assigned.')
        ->and($moves['cancel'])->toBe(OrderMoves::CANCEL_REASONS);

    // Handing a delivery order over at the counter is not a kitchen step.
    $board->call('moveOrder', 'delivered')->assertNotified('Order '.$ready->code.' has already moved on');
    expect($ready->refresh()->status->value)->toBe('ready');
});

it('refuses a move that is out of date or not a kitchen step', function () {
    $order = ($this->order)('a1', 'accepted');

    $this->actingAs($this->world->branchManager);
    $board = Livewire::test(BranchOrdersBoard::class)->call('openOrder', $order->id);

    // Someone on the restaurant app moved it on in the meantime.
    $order->forceFill(['status' => 'preparing'])->save();
    $board->call('moveOrder', 'preparing')->assertNotified('Order '.$order->code.' has already moved on');

    // Statuses only drivers or the system set.
    foreach (['picked_up', 'on_the_way', 'refunded', 'nonsense'] as $status) {
        $board->call('moveOrder', $status);
    }
    expect($order->refresh()->status->value)->toBe('preparing');
});

it('lets HQ run any branch\'s orders, and never moves another branch\'s order', function () {
    $mine = ($this->order)('a1', 'pending_acceptance');
    $elsewhere = ($this->order)('a2', 'pending_acceptance');

    $this->actingAs($this->world->hq);
    Livewire::test(BranchOrdersBoard::class, ['branchId' => $this->world->branches['a1']->id])
        ->call('openOrder', $mine->id)
        ->call('moveOrder', 'accepted', null, 15);
    expect($mine->refresh()->status->value)->toBe('accepted');

    // A branch manager whose sheet points at another branch's order moves nothing.
    $this->actingAs($this->world->branchManager);
    Livewire::test(BranchOrdersBoard::class)
        ->set('openOrderId', $elsewhere->id)
        ->call('moveOrder', 'accepted', null, 15);
    expect($elsewhere->refresh()->status->value)->toBe('pending_acceptance')
        ->and(app(OrderMoves::class)->options($elsewhere, $this->world->branchManager)['can'])->toBeFalse();
});

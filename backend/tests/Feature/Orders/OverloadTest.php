<?php

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Events\BranchStatusChanged;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    // Capacity 2: busy at 2 open orders, paused at 3.
    $this->kit->north->update(['max_parallel_orders' => 2]);
    $this->kit->south->update(['max_parallel_orders' => 2]);
    $this->pickup = fn ($branch) => $this->actingAsApp($this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->pickup($branch));
});

it('goes busy at capacity and pauses past the hard limit', function () {
    Event::fake([BranchStatusChanged::class]);

    ($this->pickup)($this->kit->north)->assertCreated();
    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Open);

    ($this->pickup)($this->kit->north)->assertCreated();
    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Busy)
        ->and($this->kit->north->auto_throttled)->toBeTrue();
    Event::assertDispatched(BranchStatusChanged::class, fn ($e) => $e->reason === 'busy' && $e->load === 2);

    ($this->pickup)($this->kit->north)->assertCreated();
    $north = $this->kit->north->refresh();
    expect($north->status)->toBe(BranchStatus::Paused)
        ->and($north->paused_until?->diffInMinutes(now(), true))->toEqualWithDelta(10, 0.1);

    ($this->pickup)($this->kit->north)->assertUnprocessable()->assertJsonPath('reason', 'paused');
});

it('reopens when the kitchen drains', function () {
    ($this->pickup)($this->kit->north);
    ($this->pickup)($this->kit->north);
    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Busy);

    $machine = app(OrderStateMachine::class);
    $order = Order::query()->where('branch_id', $this->kit->north->id)->firstOrFail();
    $machine->transition($order, OrderStatus::Accepted, Actor::staff($this->kit->northStaff));
    $machine->transition($order, OrderStatus::Preparing, Actor::staff($this->kit->northStaff));
    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Busy);

    $machine->transition($order, OrderStatus::Ready, Actor::staff($this->kit->northStaff));
    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Open)
        ->and($this->kit->north->auto_throttled)->toBeFalse();
});

it('reopens on its own when the overload pause runs out', function () {
    foreach (range(1, 3) as $n) {
        ($this->pickup)($this->kit->north);
    }
    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Paused);

    // The kitchen catches up during the pause.
    Order::query()->update(['status' => OrderStatus::Ready]);
    $this->travel(11)->minutes();

    ($this->pickup)($this->kit->north)->assertCreated();
    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Open);
});

it('never overrides a status a manager set', function () {
    $this->kit->north->update(['status' => BranchStatus::Busy, 'busy_extra_minutes' => 20]);

    ($this->pickup)($this->kit->north);
    ($this->pickup)($this->kit->north);
    ($this->pickup)($this->kit->north);

    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Busy)
        ->and($this->kit->north->auto_throttled)->toBeFalse();
});

it('uses each brand’s thresholds', function () {
    $this->kit->setting('order.busy_at_percent', 150);

    ($this->pickup)($this->kit->north);
    ($this->pickup)($this->kit->north);
    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Open);

    ($this->pickup)($this->kit->north);
    expect($this->kit->north->refresh()->status)->toBe(BranchStatus::Paused);
});

it('routes new delivery orders away from a paused branch', function () {
    foreach (range(1, 3) as $n) {
        ($this->pickup)($this->kit->north);
    }

    $this->postJson('/api/v1/orders/quote', $this->kit->delivery())
        ->assertOk()
        ->assertJsonPath('data.branch.id', $this->kit->south->id);
});

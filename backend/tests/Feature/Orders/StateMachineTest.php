<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\ActorType;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Domain\Orders\TransitionDenied;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->machine = app(OrderStateMachine::class);
    $this->order = function (OrderStatus $status, OrderType $type = OrderType::Delivery, PaymentStatus $payment = PaymentStatus::Pending): Order {
        return Order::query()->create([
            'code' => Order::newCode(), 'company_id' => $this->kit->company->id, 'brand_id' => $this->kit->brand->id,
            'branch_id' => $this->kit->north->id, 'original_branch_id' => $this->kit->north->id,
            'customer_id' => Customer::for($this->kit->customer)->id, 'type' => $type, 'status' => $status,
            'subtotal' => 5000, 'delivery_fee' => 700, 'total' => 5700, 'currency' => 'SAR',
            'payment_method' => 'cash', 'payment_status' => $payment,
            'predicted_prep_min' => 12, 'quoted_eta_min' => 30, 'accepted_at' => now(),
            'idempotency_key' => uniqid('sm', true), 'request_hash' => 'x',
        ])->refresh();
    };
});

/**
 * Every (from, to) pair, so a lifecycle change shows up here first.
 *
 * @return array<string, array{OrderStatus, OrderStatus}>
 */
function allTransitions(): array
{
    $pairs = [];
    foreach (OrderStatus::cases() as $from) {
        foreach (OrderStatus::cases() as $to) {
            $pairs["{$from->value} → {$to->value}"] = [$from, $to];
        }
    }

    return $pairs;
}

it('allows exactly the lifecycle transitions', function (OrderStatus $from, OrderStatus $to) {
    // Use the order type and payment that make each status reachable.
    $type = ($from === OrderStatus::Ready && $to === OrderStatus::Delivered) ? OrderType::Pickup : OrderType::Delivery;
    $payment = $to === OrderStatus::Refunded ? PaymentStatus::Paid : PaymentStatus::Pending;
    $order = ($this->order)($from, $type, $payment);

    $allowed = $from->canMoveTo($to);

    if ($allowed) {
        $this->machine->transition($order, $to, Actor::system());
        expect($order->refresh()->status)->toBe($to)
            ->and($order->events()->latest('id')->first()?->to_status)->toBe($to->value);
    } else {
        expect(fn () => $this->machine->transition($order, $to, Actor::system()))->toThrow(TransitionDenied::class);
        expect($order->refresh()->status)->toBe($from)->and($order->events()->count())->toBe(0);
    }
})->with(allTransitions());

it('walks the full delivery path, stamping times and settling cash on delivery', function () {
    Event::fake([OrderStatusChanged::class]);
    $order = ($this->order)(OrderStatus::PendingAcceptance);
    $driver = $this->kit->customer; // any user; drivers arrive in Phase 4

    $path = [
        [OrderStatus::Accepted, Actor::staff($this->kit->northStaff)],
        [OrderStatus::Preparing, Actor::staff($this->kit->northStaff)],
        [OrderStatus::Ready, Actor::staff($this->kit->northStaff)],
        [OrderStatus::DriverAssigned, Actor::system()],
        [OrderStatus::DriverAtBranch, Actor::driver($driver)],
        [OrderStatus::PickedUp, Actor::driver($driver)],
        [OrderStatus::OnTheWay, Actor::driver($driver)],
        [OrderStatus::Arrived, Actor::driver($driver)],
        [OrderStatus::Delivered, Actor::driver($driver)],
    ];

    $this->travel(1)->minutes();
    foreach ($path as $i => [$status, $actor]) {
        if ($status === OrderStatus::Ready) {
            $this->travel(13)->minutes();
        }
        $this->machine->transition($order, $status, $actor);
    }

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Delivered)
        ->and($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and($order->actual_prep_min)->toBe(13)
        ->and($order->ready_actual_at)->not->toBeNull()
        ->and($order->delivered_at)->not->toBeNull()
        ->and($order->events()->pluck('to_status')->all())->toBe(array_map(fn ($step) => $step[0]->value, $path))
        ->and($order->events()->first()?->actor_type)->toBe(ActorType::Staff)
        ->and($order->events()->get()->last()?->actor_type)->toBe(ActorType::Driver);

    Event::assertDispatchedTimes(OrderStatusChanged::class, count($path));
    Event::assertDispatched(OrderStatusChanged::class, fn (OrderStatusChanged $e) => $e->from === OrderStatus::Arrived && $e->to === OrderStatus::Delivered);
});

it('re-predicts prep with the live kitchen when the branch accepts', function () {
    $order = ($this->order)(OrderStatus::PendingAcceptance);
    $order->items()->create(['product_id' => $this->kit->burger->id, 'name_en' => 'Burger', 'name_ar' => 'برجر', 'unit_price' => 3000, 'quantity' => 1, 'line_total' => 3000, 'prep_minutes' => 10]);
    foreach (range(1, 3) as $n) {
        ($this->order)(OrderStatus::Preparing);
    }

    $this->machine->transition($order, OrderStatus::Accepted, Actor::staff($this->kit->northStaff));

    // 10 min burger + 2 min × 3 orders already cooking.
    expect($order->refresh()->predicted_prep_min)->toBe(16)
        ->and($order->ready_at?->diffInMinutes($order->accepted_at, true))->toEqual(16.0);
});

it('keeps delivery statuses to delivery orders and counter handover to pickup orders', function () {
    $pickup = ($this->order)(OrderStatus::Ready, OrderType::Pickup);
    expect(fn () => $this->machine->transition($pickup, OrderStatus::DriverAssigned, Actor::system()))
        ->toThrow(TransitionDenied::class, 'Only delivery orders can be “Driver on the way to the restaurant”.');

    $delivery = ($this->order)(OrderStatus::Ready);
    expect(fn () => $this->machine->transition($delivery, OrderStatus::Delivered, Actor::system()))
        ->toThrow(TransitionDenied::class, 'Only pickup orders are handed over at the counter.');
});

it('refunds only what was paid', function () {
    $unpaid = ($this->order)(OrderStatus::CancelledByBranch, OrderType::Delivery, PaymentStatus::Voided);
    expect(fn () => $this->machine->transition($unpaid, OrderStatus::Refunded, Actor::staff($this->kit->northStaff)))
        ->toThrow(TransitionDenied::class, 'Nothing was paid, so there is nothing to refund.');

    $paid = ($this->order)(OrderStatus::Delivered, OrderType::Delivery, PaymentStatus::Paid);
    $this->machine->transition($paid, OrderStatus::Refunded, Actor::staff($this->kit->northStaff));
    expect($paid->refresh()->payment_status)->toBe(PaymentStatus::Refunded);
});

it('answers an illegal status change over the API with a clear 409', function () {
    $order = ($this->order)(OrderStatus::PendingAcceptance);

    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->postJson("/api/v1/orders/{$order->code}/status", ['status' => 'ready'])
        ->assertStatus(409)
        ->assertJsonPath('message', 'An order that is “Waiting for the restaurant” can’t become “Ready”.')
        ->assertJsonPath('from', 'pending_acceptance')
        ->assertJsonPath('to', 'ready');
});

it('answers a repeated tap with the order, once', function () {
    $order = ($this->order)(OrderStatus::PendingAcceptance);
    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->postJson("/api/v1/orders/{$order->code}/status", ['status' => 'accepted', 'prep_minutes' => 25])
        ->assertOk();
    $acceptedAt = $order->refresh()->accepted_at;

    // The reply was lost on weak Wi-Fi and the app sends the same tap again.
    Event::fake([OrderStatusChanged::class]);
    $this->travel(5)->seconds();
    $this->postJson("/api/v1/orders/{$order->code}/status", ['status' => 'accepted', 'prep_minutes' => 25])
        ->assertOk()
        ->assertJsonPath('data.status', 'accepted')
        ->assertJsonPath('data.timing.predicted_prep_min', 25);

    Event::assertNotDispatched(OrderStatusChanged::class);
    expect($order->refresh()->accepted_at->equalTo($acceptedAt))->toBeTrue()
        ->and($order->events()->where('to_status', 'accepted')->count())->toBe(1);
});

it('tells a colleague who was a moment later that the order was already accepted', function () {
    $order = ($this->order)(OrderStatus::PendingAcceptance);
    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->postJson("/api/v1/orders/{$order->code}/status", ['status' => 'accepted'])->assertOk();

    $this->actingAsApp($this->kit->manager($this->kit->north), 'restaurant')
        ->postJson("/api/v1/orders/{$order->code}/status", ['status' => 'accepted'])
        ->assertStatus(409)
        ->assertJsonPath('from', 'accepted');
});

it('needs a reason to reject, and keeps driver statuses out of the restaurant’s hands', function () {
    $order = ($this->order)(OrderStatus::PendingAcceptance);
    $this->actingAsApp($this->kit->northStaff, 'restaurant');

    $this->postJson("/api/v1/orders/{$order->code}/status", ['status' => 'rejected'])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson("/api/v1/orders/{$order->code}/status", ['status' => 'picked_up'])
        ->assertUnprocessable()->assertJsonPath('errors.status.0', 'The restaurant can’t set this status.');

    $this->postJson("/api/v1/orders/{$order->code}/status", ['status' => 'rejected', 'reason' => 'out_of_stock'])
        ->assertOk()->assertJsonPath('data.cancel_reason', 'out_of_stock');
});

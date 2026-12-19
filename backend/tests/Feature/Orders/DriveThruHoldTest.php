<?php

use App\Domain\Notifications\BranchOrderPush;
use App\Domain\Notifications\Listeners\SendBranchOrderPush;
use App\Domain\Notifications\Managers\SlaMonitor;
use App\Domain\Orders\Events\CustomerCheckedIn;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Support\BranchLoad;
use App\Domain\Tracking\Events\TrackingUpdated;
use App\Domain\Tracking\TrackingPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
    $this->kit = OrderKit::build();
    $this->kit->south->update(['drive_thru' => true, 'drive_thru_lanes' => [['en' => 'Lane 1', 'ar' => 'المسار 1']]]);
    $this->order = function (array $overrides = []): string {
        return $this->actingAsApp($this->kit->customer, 'customer')
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/orders', $this->kit->pickup($this->kit->south, [
                'type' => 'drive_thru', 'vehicle' => ['plate' => '777', 'color' => 'Silver'], ...$overrides,
            ]))
            ->assertCreated()
            ->json('data.code');
    };
    $this->accept = function (string $code): void {
        $this->actingAsApp($this->kit->southStaff, 'restaurant')
            ->postJson("/api/v1/orders/{$code}/status", ['status' => 'accepted'])->assertOk();
    };
});

it('holds the order until the customer sets off, then starts the clock and tells the kitchen', function () {
    $code = ($this->order)(['start' => 'on_the_way']);
    ($this->accept)($code);
    $order = Order::query()->where('code', $code)->sole();

    // Held: no ready time, not counted as cooking, never late.
    expect($order->start_on_way)->toBeTrue()
        ->and($order->isHeldForCustomer())->toBeTrue()
        ->and($order->ready_at)->toBeNull()
        ->and(app(BranchLoad::class)->inKitchen($this->kit->south))->toBe(0);
    $this->travel(2)->hours();
    expect(app(SlaMonitor::class)->sweep())->toBe(0);

    $this->actingAsApp($this->kit->customer, 'customer')->getJson("/api/v1/orders/{$code}")->assertOk()
        ->assertJsonPath('data.drive_thru.start_on_way', true)
        ->assertJsonPath('data.drive_thru.held', true);

    Event::fake([CustomerCheckedIn::class]);
    $this->postJson("/api/v1/orders/{$code}/on-the-way")->assertOk()
        ->assertJsonPath('data.drive_thru.held', false);

    $order->refresh();
    expect($order->ready_at?->equalTo(CarbonImmutable::now()->addMinutes($order->predicted_prep_min)))->toBeTrue()
        ->and($order->promised_at?->equalTo($order->ready_at))->toBeTrue()
        ->and(app(BranchLoad::class)->inKitchen($this->kit->south))->toBe(1);
    Event::assertDispatched(CustomerCheckedIn::class, fn (CustomerCheckedIn $e) => $e->kind === 'on_the_way' && $e->released);
});

it('counts a shared location or an arrival as setting off', function () {
    $code = ($this->order)(['start' => 'on_the_way']);
    ($this->accept)($code);
    $south = $this->kit->south->refresh();
    Event::fake([CustomerCheckedIn::class]);

    $this->actingAsApp($this->kit->customer, 'customer')
        ->postJson("/api/v1/orders/{$code}/location", ['lat' => $south->lat + 0.05, 'lng' => $south->lng])->assertOk()
        ->assertJsonPath('data.drive_thru.held', false)
        ->assertJsonPath('data.drive_thru.on_the_way_at', fn ($at) => $at !== null);
    Event::assertDispatched(CustomerCheckedIn::class, fn (CustomerCheckedIn $e) => $e->kind === 'on_the_way' && $e->released);

    $other = ($this->order)(['start' => 'on_the_way']);
    $this->postJson("/api/v1/orders/{$other}/arrived")->assertOk()->assertJsonPath('data.drive_thru.held', false);
    Event::assertDispatched(CustomerCheckedIn::class, fn (CustomerCheckedIn $e) => $e->kind === 'arrived' && $e->released);
});

it('starts right away unless asked, and only for drive-thru', function () {
    $now = ($this->order)();
    $this->actingAsApp($this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->pickup($this->kit->south, ['type' => 'drive_thru', 'vehicle' => ['plate' => '777', 'color' => 'Silver'], 'start' => 'later']))
        ->assertUnprocessable()->assertJsonValidationErrors('start');
    $pickup = $this->actingAsApp($this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->pickup($this->kit->south, ['start' => 'on_the_way']))
        ->assertCreated()->json('data.code');

    expect(Order::query()->where('code', $now)->sole()->start_on_way)->toBeFalse()
        ->and(Order::query()->where('code', $pickup)->sole()->start_on_way)->toBeFalse();
    ($this->accept)($now);
    expect(Order::query()->where('code', $now)->sole()->ready_at)->not->toBeNull();
});

it('wakes the tablet to start a held order, with the car', function () {
    $code = ($this->order)(['start' => 'on_the_way']);
    $order = Order::query()->where('code', $code)->sole();
    $released = new CustomerCheckedIn($order, CustomerCheckedIn::ON_THE_WAY, released: true);

    expect(app(SendBranchOrderPush::class)->shouldQueue($released))->toBeTrue()
        ->and(app(SendBranchOrderPush::class)->shouldQueue(new CustomerCheckedIn($order, CustomerCheckedIn::ON_THE_WAY)))->toBeFalse();

    $message = app(BranchOrderPush::class)->message($order, $order->branch_id, BranchOrderPush::START, 0, 2, 'en');
    expect($message->data['type'])->toBe('order.start_now')
        ->and($message->data['title'])->toBe('Start #'.$code.' · the car set off')
        ->and($message->data['body'])->toBe('Silver · 777');
});

it('promises no time while held, and tells the tracking page when the clock starts', function () {
    $code = ($this->order)(['start' => 'on_the_way']);
    ($this->accept)($code);
    $order = Order::query()->where('code', $code)->sole();
    expect(TrackingPresenter::eta($order))->toBe(['promised_at' => null, 'minutes_left' => null]);

    Event::fake([TrackingUpdated::class]);
    $this->actingAsApp($this->kit->customer, 'customer')->postJson("/api/v1/orders/{$code}/on-the-way")->assertOk();

    Event::assertDispatched(TrackingUpdated::class);
    expect(TrackingPresenter::eta($order->refresh())['minutes_left'])->toBe($order->predicted_prep_min);
});

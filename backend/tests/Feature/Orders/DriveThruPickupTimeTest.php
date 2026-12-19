<?php

use App\Domain\Notifications\BranchOrderPush;
use App\Domain\Notifications\Managers\SlaMonitor;
use App\Domain\Orders\DriveThru\KitchenStarts;
use App\Domain\Orders\Events\CustomerCheckedIn;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Support\BranchLoad;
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
    $this->place = function (array $overrides = []) {
        return $this->actingAsApp($this->kit->customer, 'customer')
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/orders', $this->kit->pickup($this->kit->south, [
                'type' => 'drive_thru', 'vehicle' => ['plate' => '777', 'color' => 'Silver'], ...$overrides,
            ]));
    };
    $this->accept = function (string $code, int $prep = 15): void {
        $this->actingAsApp($this->kit->southStaff, 'restaurant')
            ->postJson("/api/v1/orders/{$code}/status", ['status' => 'accepted', 'prep_minutes' => $prep])->assertOk();
    };
});

it('offers a pickup time every quarter hour from half an hour ahead to the end of tomorrow, while open', function () {
    // Open all day (Riyadh, UTC+3): 12:30Z today to 23:45 local tomorrow.
    $times = $this->getJson("/api/v1/branches/{$this->kit->south->id}/pickup-times")->assertOk()
        ->assertJsonPath('data.timezone', 'Asia/Riyadh')
        ->assertJsonPath('data.step_minutes', 15)
        ->json('data.times');
    expect($times[0])->toBe('2026-12-20T12:30:00Z')
        ->and(end($times))->toBe('2026-12-21T20:45:00Z')
        ->and($times)->toHaveCount(130);

    // Open 16:00–17:00 local only: four quarters a day.
    $this->kit->south->update(['opening_hours' => array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], [['16:00', '17:00']])]);
    $times = $this->getJson("/api/v1/branches/{$this->kit->south->id}/pickup-times")->assertOk()->json('data.times');
    expect($times)->toBe([
        '2026-12-20T13:00:00Z', '2026-12-20T13:15:00Z', '2026-12-20T13:30:00Z', '2026-12-20T13:45:00Z',
        '2026-12-21T13:00:00Z', '2026-12-21T13:15:00Z', '2026-12-21T13:30:00Z', '2026-12-21T13:45:00Z',
    ]);

    // Only drive-thru branches.
    $this->getJson("/api/v1/branches/{$this->kit->north->id}/pickup-times")->assertNotFound();
});

it('promises the chosen time and tells the kitchen to start prep minutes before', function () {
    $code = ($this->place)(['start' => 'scheduled', 'pickup_at' => '2026-12-20T14:00:00Z'])->assertCreated()->json('data.code');
    ($this->accept)($code, 15);
    $order = Order::query()->where('code', $code)->sole();

    expect($order->pickup_at?->toIso8601ZuluString())->toBe('2026-12-20T14:00:00Z')
        ->and($order->kitchen_start_at?->toIso8601ZuluString())->toBe('2026-12-20T13:45:00Z')
        ->and($order->ready_at?->equalTo($order->pickup_at))->toBeTrue()
        ->and($order->promised_at?->equalTo($order->pickup_at))->toBeTrue()
        ->and($order->isWaitingForPickupTime())->toBeTrue()
        ->and(app(BranchLoad::class)->inKitchen($this->kit->south))->toBe(0);

    $this->actingAsApp($this->kit->customer, 'customer')->getJson("/api/v1/orders/{$code}")->assertOk()
        ->assertJsonPath('data.drive_thru.pickup_at', '2026-12-20T14:00:00Z')
        ->assertJsonPath('data.drive_thru.kitchen_start_at', '2026-12-20T13:45:00Z')
        ->assertJsonPath('data.drive_thru.scheduled', true)
        ->assertJsonPath('data.drive_thru.held', false);

    Event::fake([CustomerCheckedIn::class]);
    expect(app(KitchenStarts::class)->sweep())->toBe(0)
        ->and(app(SlaMonitor::class)->sweep())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-12-20 13:45:00', 'UTC'));
    expect(app(KitchenStarts::class)->sweep())->toBe(1)
        ->and(app(KitchenStarts::class)->sweep())->toBe(0);
    Event::assertDispatchedTimes(CustomerCheckedIn::class, 1);
    Event::assertDispatched(CustomerCheckedIn::class, fn (CustomerCheckedIn $e) => $e->kind === 'start' && $e->released && $e->order->code === $code);

    $order->refresh();
    expect($order->kitchen_started_at?->toIso8601ZuluString())->toBe('2026-12-20T13:45:00Z')
        ->and($order->isWaitingForPickupTime())->toBeFalse()
        ->and(app(BranchLoad::class)->inKitchen($this->kit->south))->toBe(1);
});

it('starts at once when the pickup time is too near for the prep time', function () {
    $code = ($this->place)(['start' => 'scheduled', 'pickup_at' => '2026-12-20T12:30:00Z'])->assertCreated()->json('data.code');
    $this->travel(20)->minutes();
    ($this->accept)($code, 15);
    $order = Order::query()->where('code', $code)->sole();

    // 12:20 + 15 min is past 12:30: ready at 12:35, starting now.
    expect($order->kitchen_started_at?->toIso8601ZuluString())->toBe('2026-12-20T12:20:00Z')
        ->and($order->ready_at?->toIso8601ZuluString())->toBe('2026-12-20T12:35:00Z')
        ->and($order->isWaitingForPickupTime())->toBeFalse();
});

it('starts a pickup-time order when the car arrives first', function () {
    $code = ($this->place)(['start' => 'scheduled', 'pickup_at' => '2026-12-20T16:00:00Z'])->assertCreated()->json('data.code');
    ($this->accept)($code, 12);
    Event::fake([CustomerCheckedIn::class]);

    // "I'm on my way" does not move a pickup time.
    $this->actingAsApp($this->kit->customer, 'customer')->postJson("/api/v1/orders/{$code}/on-the-way")->assertOk()
        ->assertJsonPath('data.drive_thru.scheduled', true);
    Event::assertDispatched(CustomerCheckedIn::class, fn (CustomerCheckedIn $e) => $e->kind === 'on_the_way' && ! $e->released);

    $this->postJson("/api/v1/orders/{$code}/arrived")->assertOk()->assertJsonPath('data.drive_thru.scheduled', false);
    Event::assertDispatched(CustomerCheckedIn::class, fn (CustomerCheckedIn $e) => $e->kind === 'arrived' && $e->released);
    $order = Order::query()->where('code', $code)->sole();
    expect($order->ready_at?->toIso8601ZuluString())->toBe('2026-12-20T12:12:00Z')
        ->and($order->kitchen_started_at)->not->toBeNull();
});

it('takes only a pickup time the branch offers', function () {
    ($this->place)(['start' => 'scheduled'])->assertUnprocessable()->assertJsonValidationErrors('pickup_at');
    ($this->place)(['start' => 'scheduled', 'pickup_at' => '2026-12-20T12:10:00Z'])->assertUnprocessable()->assertJsonValidationErrors('pickup_at');
    ($this->place)(['start' => 'scheduled', 'pickup_at' => '2026-12-23T12:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('pickup_at');

    $this->kit->south->update(['opening_hours' => array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], [['10:00', '17:00']])]);
    ($this->place)(['start' => 'scheduled', 'pickup_at' => '2026-12-20T18:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('pickup_at');

    // A pickup (not drive-thru) order ignores it.
    $this->actingAsApp($this->kit->customer, 'customer')->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->pickup($this->kit->south, ['start' => 'scheduled']))->assertCreated();
});

it('tells the kitchen which pickup time to start for', function () {
    $code = ($this->place)(['start' => 'scheduled', 'pickup_at' => '2026-12-20T14:00:00Z'])->assertCreated()->json('data.code');
    $order = Order::query()->where('code', $code)->sole();

    $message = app(BranchOrderPush::class)->message($order, $this->kit->south->id, BranchOrderPush::START, 0, 1, 'en');
    expect($message->data['title'])->toBe("Start #{$code} · pickup at 17:00")
        ->and($message->data['body'])->toBe('Silver · 777');
});

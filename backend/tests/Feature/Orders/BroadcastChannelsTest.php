<?php

use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();

    $this->code = $this->actingAsApp($this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->delivery())
        ->json('data.code');
    $this->order = Order::query()->where('code', $this->code)->sole();

    // Sign channel auth like Reverb does (signing needs no server).
    // Switched on after checkout, so placing the order doesn't try to reach one.
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    app(BroadcastManager::class)->purge('reverb');
    // Channels register on the broadcaster that was default at boot; register them on this one.
    require base_path('routes/channels.php');

    $this->canJoin = function (User $user, string $app, string $channel): bool {
        $status = $this->actingAsApp($user, $app)
            ->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-'.$channel])
            ->status();

        return $status === 200;
    };
});

it('lets only the branch’s staff onto its live board', function () {
    expect(($this->canJoin)($this->kit->northStaff, 'restaurant', 'branch.'.$this->kit->north->id))->toBeTrue()
        ->and(($this->canJoin)($this->kit->southStaff, 'restaurant', 'branch.'.$this->kit->north->id))->toBeFalse()
        ->and(($this->canJoin)($this->kit->customer, 'customer', 'branch.'.$this->kit->north->id))->toBeFalse();
});

it('lets the customer and the branch follow an order, and nobody else', function () {
    $channel = 'order.'.$this->order->id;

    expect(($this->canJoin)($this->kit->customer, 'customer', $channel))->toBeTrue()
        ->and(($this->canJoin)($this->kit->northStaff, 'restaurant', $channel))->toBeTrue()
        ->and(($this->canJoin)($this->kit->otherCustomer, 'customer', $channel))->toBeFalse()
        ->and(($this->canJoin)($this->kit->southStaff, 'restaurant', $channel))->toBeFalse();
});

it('keeps a driver’s channel to that driver', function () {
    $driver = User::factory()->driver()->create()->refresh();
    $other = User::factory()->driver()->create()->refresh();

    expect(($this->canJoin)($driver, 'driver', 'driver.'.$driver->id))->toBeTrue()
        ->and(($this->canJoin)($other, 'driver', 'driver.'.$driver->id))->toBeFalse()
        ->and(($this->canJoin)($this->kit->customer, 'customer', 'driver.'.$this->kit->customer->id))->toBeFalse();
});

it('broadcasts status changes to the branch board and the order channel', function () {
    Event::fake([OrderStatusChanged::class]);

    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->postJson("/api/v1/orders/{$this->code}/status", ['status' => 'accepted'])->assertOk();

    Event::assertDispatched(OrderStatusChanged::class, function (OrderStatusChanged $event) {
        $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());

        return $channels === ['private-branch.'.$this->kit->north->id, 'private-order.'.$this->order->id]
            && $event->broadcastAs() === 'order.status_changed'
            && $event->broadcastWith()['status'] === 'accepted'
            && $event->broadcastWith()['code'] === $this->code;
    });
});

<?php

use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds the demo customer with a delivered, trackable order and a wallet, idempotently', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $sara = User::where('phone', '+966500000007')->sole();
    $order = Order::query()->where('code', 'BH7K2Q')->sole();

    expect(Order::query()->count())->toBe(1)
        ->and($order->tracking_token)->toHaveLength(32)
        ->and(LoyaltyEntry::query()->count())->toBe(2)
        ->and((int) LoyaltyEntry::query()->sum('points'))->toBe(1240);

    $this->actingAsApp($sara, 'customer')->getJson('/api/v1/me/loyalty')
        ->assertOk()
        ->assertJsonPath('data.balance', 1240)
        ->assertJsonPath('data.value', 6200)
        ->assertJsonPath('data.ledger.0.type', 'earn')
        ->assertJsonPath('data.ledger.0.order_code', 'BH7K2Q');

    $this->getJson('/api/v1/orders/BH7K2Q')
        ->assertOk()
        ->assertJsonPath('data.status', 'delivered')
        ->assertJsonPath('data.can_rate', true)
        ->assertJsonPath('data.points_earned', intdiv($order->subtotal, 100))
        ->assertJsonPath('data.timeline.9.status', 'delivered');

    $this->getJson('/api/v1/track/BH7K2Q?k='.$order->tracking_token)->assertOk()->assertJsonPath('data.is_final', true);
});

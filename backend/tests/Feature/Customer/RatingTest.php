<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\Rating;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->now = CarbonImmutable::parse('2026-12-17 12:00:00', 'UTC');
    $this->travelTo($this->now);
    $this->kit = OrderKit::build();
    $this->driver = $this->kit->driver();

    $this->pickup = $this->kit->order($this->kit->north, ['type' => 'pickup', 'delivered_at' => $this->now->subHour()]);
    $this->delivery = $this->kit->deliveryOrder($this->kit->north, overrides: [
        'status' => 'delivered', 'driver_id' => $this->driver->user_id, 'delivered_at' => $this->now->subHour(),
    ]);
    $this->rate = fn (Order $order, array $body, $user = null) => $this->actingAsApp($user ?? $this->kit->customer, 'customer')
        ->postJson("/api/v1/orders/{$order->code}/rating", $body);
});

it('rates the food of a pickup order once', function () {
    $this->actingAsApp($this->kit->customer, 'customer')->getJson("/api/v1/orders/{$this->pickup->code}")
        ->assertJsonPath('data.can_rate', true)->assertJsonPath('data.rating', null);

    ($this->rate)($this->pickup, ['food_stars' => 5, 'tags' => ['hot', 'hot', 'fast'], 'comment' => '  Lovely  '])
        ->assertCreated()
        ->assertExactJson(['data' => ['food_stars' => 5, 'delivery_stars' => null, 'tags' => ['hot', 'fast'], 'comment' => 'Lovely', 'review_url' => null, 'apology_coupon' => null]]);

    ($this->rate)($this->pickup, ['food_stars' => 4])->assertStatus(409)->assertJsonValidationErrors('rating');

    $this->getJson("/api/v1/orders/{$this->pickup->code}")
        ->assertJsonPath('data.can_rate', false)
        ->assertJsonPath('data.rating.food_stars', 5);
});

it('wants delivery stars only for deliveries a driver brought', function () {
    ($this->rate)($this->pickup, ['food_stars' => 5, 'delivery_stars' => 4])->assertUnprocessable()->assertJsonValidationErrors('delivery_stars');
    ($this->rate)($this->delivery, ['food_stars' => 5])->assertUnprocessable()->assertJsonValidationErrors('delivery_stars');
    ($this->rate)($this->delivery, ['food_stars' => 6, 'delivery_stars' => 0])->assertUnprocessable()->assertJsonValidationErrors(['food_stars', 'delivery_stars']);

    expect(Rating::query()->count())->toBe(0);
});

it('recomputes the driver’s rating from their last 100 delivery ratings', function () {
    $customer = Customer::for($this->kit->customer);
    foreach ([5, 4, 4] as $stars) {
        $old = $this->kit->deliveryOrder($this->kit->north, overrides: ['status' => 'delivered', 'driver_id' => $this->driver->user_id, 'delivered_at' => $this->now->subDay()]);
        Rating::query()->create([
            'order_id' => $old->id, 'customer_id' => $customer->id, 'company_id' => $this->kit->company->id,
            'branch_id' => $this->kit->north->id, 'driver_id' => $this->driver->id, 'food_stars' => 5, 'delivery_stars' => $stars,
        ]);
    }

    ($this->rate)($this->delivery, ['food_stars' => 4, 'delivery_stars' => 2])
        ->assertCreated()->assertJsonPath('data.delivery_stars', 2);

    // (5 + 4 + 4 + 2) / 4 = 3.75
    expect($this->driver->refresh()->rating)->toBe(3.75)
        ->and(Rating::query()->where('order_id', $this->delivery->id)->sole()->driver_id)->toBe($this->driver->id);
});

it('refuses ratings before delivery, after 7 days and from someone else', function () {
    $open = $this->kit->deliveryOrder($this->kit->north);
    ($this->rate)($open, ['food_stars' => 5])->assertUnprocessable()->assertJsonValidationErrors('rating');

    $old = $this->kit->order($this->kit->north, ['type' => 'pickup', 'delivered_at' => $this->now->subDays(7)->subMinute()]);
    ($this->rate)($old, ['food_stars' => 5])->assertUnprocessable()->assertJsonValidationErrors('rating');
    $this->getJson("/api/v1/orders/{$old->code}")->assertJsonPath('data.can_rate', false);

    ($this->rate)($this->pickup, ['food_stars' => 5], $this->kit->otherCustomer)->assertForbidden();
    ($this->rate)($this->pickup, ['food_stars' => 5], $this->kit->northStaff)->assertForbidden();
});

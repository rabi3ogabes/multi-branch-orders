<?php

use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Models\DriverCashEntry;
use App\Domain\Drivers\Models\DriverEarning;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    // 13:00 in Riyadh: lunch peak.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00', 'UTC'));
});

it('runs an order from checkout to a delivery with the customer code', function () {
    $kit = $this->kit;
    $driver = $kit->driver(24.7020, 46.7000);
    $tick = fn () => app(Dispatcher::class)->sweep();

    // Customer orders, the branch accepts.
    $code = $this->actingAsApp($kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $kit->delivery())
        ->assertCreated()
        ->json('data.code');
    $order = Order::query()->where('code', $code)->sole();
    $this->actingAsApp($kit->northStaff, 'restaurant')
        ->postJson("/api/v1/orders/{$code}/status", ['status' => 'accepted', 'prep_minutes' => 15])->assertOk();

    // Too early to send a driver: 15 min prep, the driver is minutes away.
    $tick();
    expect($order->refresh()->trip_id)->toBeNull();

    // The kitchen is fast: ready now. The next tick plans and offers.
    $this->actingAsApp($kit->northStaff, 'restaurant')
        ->postJson("/api/v1/orders/{$code}/status", ['status' => 'preparing'])->assertOk();
    $this->travel(4)->minutes();
    $this->actingAsApp($kit->northStaff, 'restaurant')
        ->postJson("/api/v1/orders/{$code}/status", ['status' => 'ready'])->assertOk();
    $driver->forceFill(['last_seen_at' => CarbonImmutable::now()])->save();
    $tick();

    $offer = $this->actingAsApp($driver->user, 'driver')
        ->getJson('/api/v1/driver/offers/current')
        ->assertOk()
        ->assertJsonPath('data.orders_count', 1)
        ->assertJsonPath('data.cash_to_collect', $order->refresh()->total)
        ->json('data');
    expect($offer['earnings'])->toBeGreaterThan(0);

    $trip = $this->actingAsApp($driver->user, 'driver')
        ->postJson("/api/v1/driver/offers/{$offer['id']}/accept")
        ->assertOk()
        ->assertJsonPath('data.status', 'assigned')
        ->assertJsonPath('data.next_action', 'arrive_branch')
        ->assertJsonPath('data.stops.0.order_code', $code)
        ->json('data');
    expect($order->refresh()->status->value)->toBe('driver_assigned')
        ->and($order->driver_id)->toBe($driver->user_id);

    $this->actingAsApp($driver->user, 'driver')
        ->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch")
        ->assertOk()->assertJsonPath('data.next_action', 'pickup');
    $this->actingAsApp($driver->user, 'driver')
        ->postJson("/api/v1/driver/trips/{$trip['id']}/pickup", ['order_codes' => [$code]])
        ->assertOk()->assertJsonPath('data.status', 'picked_up')->assertJsonPath('data.next_action', 'arrive_customer');
    expect($order->refresh()->status->value)->toBe('on_the_way');

    $this->travel(8)->minutes();
    $this->actingAsApp($driver->user, 'driver')
        ->postJson("/api/v1/driver/orders/{$code}/arrived", ['lat' => $order->delivery_lat, 'lng' => $order->delivery_lng])
        ->assertOk()->assertJsonPath('data.next_action', 'deliver');

    $this->actingAsApp($driver->user, 'driver')
        ->postJson("/api/v1/driver/orders/{$code}/deliver", [
            'method' => 'otp', 'otp' => $order->refresh()->delivery_otp, 'cash_collected' => $order->total,
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.next_action', 'done');

    $order->refresh();
    expect($order->status->value)->toBe('delivered')
        ->and($order->payment_status->value)->toBe('paid')
        ->and($order->proof_method)->toBe('otp')
        ->and($order->cash_collected)->toBe($order->total);

    $driver->refresh();
    $tripModel = Trip::query()->findOrFail($trip['id']);
    expect($driver->status->value)->toBe('available')
        ->and($driver->cash_in_hand)->toBe($order->total)
        ->and($driver->last_order_at)->not->toBeNull()
        ->and(DriverCashEntry::query()->where('driver_id', $driver->id)->sum('amount'))->toEqual($order->total)
        ->and(DriverEarning::query()->where('trip_id', $tripModel->id)->sum('amount'))->toEqual($tripModel->earnings)
        ->and(DriverEarning::query()->where('trip_id', $tripModel->id)->where('type', 'peak_bonus')->exists())->toBeTrue()
        ->and($driver->currentShift?->orders_count)->toBe(1);

    $this->actingAsApp($driver->user, 'driver')->getJson('/api/v1/driver/trips/current')->assertExactJson(['data' => null]);
    $this->actingAsApp($driver->user, 'driver')->getJson('/api/v1/driver/earnings?period=today')
        ->assertOk()
        ->assertJsonPath('data.total', $tripModel->earnings)
        ->assertJsonPath('data.trips_count', 1)
        ->assertJsonPath('data.orders_count', 1);
});

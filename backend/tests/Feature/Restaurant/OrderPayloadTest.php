<?php

use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00:00', 'UTC'));
    $this->kit->customer->forceFill(['name' => 'Sara Al-Qahtani', 'phone' => '+966501234821'])->save();

    $this->code = $this->actingAsApp($this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->delivery())
        ->assertCreated()
        ->json('data.code');
    $this->status = fn (array $body) => $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->postJson("/api/v1/orders/{$this->code}/status", $body);
});

it('shows the board with customer, driver and elapsed time', function () {
    $this->travel(312)->seconds();

    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->getJson("/api/v1/branches/{$this->kit->north->id}/orders")
        ->assertOk()
        ->assertJsonPath('data.0.code', $this->code)
        ->assertJsonPath('data.0.customer', ['name' => 'Sara', 'phone_last4' => '4821', 'orders_count' => 1])
        ->assertJsonPath('data.0.driver', null)
        ->assertJsonPath('data.0.elapsed', ['since_placed_sec' => 312, 'late_by_sec' => 0])
        ->assertJsonPath('data.0.timeline.1.status', 'pending_acceptance')
        ->assertJsonPath('data.0.items.0.name', 'Classic Burger');
});

it('never shows the customer block to the customer', function () {
    $this->actingAsApp($this->kit->customer, 'customer')
        ->getJson("/api/v1/orders/{$this->code}")
        ->assertOk()
        ->assertJsonPath('data.customer', null)
        ->assertJsonPath('data.driver', null)
        ->assertJsonStructure(['data' => ['elapsed' => ['since_placed_sec', 'late_by_sec']]]);

    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->getJson("/api/v1/orders/{$this->code}")
        ->assertOk()
        ->assertJsonPath('data.customer.name', 'Sara');
});

it('counts how late an order is against its predicted ready time', function () {
    ($this->status)(['status' => 'accepted', 'prep_minutes' => 10])->assertOk();
    $this->travel(15)->minutes();

    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->getJson("/api/v1/branches/{$this->kit->north->id}/orders")
        ->assertJsonPath('data.0.elapsed.late_by_sec', 300)
        ->assertJsonPath('data.0.elapsed.since_placed_sec', 900);
});

it('lets the kitchen set its own prep time when accepting', function () {
    $response = ($this->status)(['status' => 'accepted', 'prep_minutes' => 25])
        ->assertOk()
        ->assertJsonPath('data.status', 'accepted')
        ->assertJsonPath('data.timing.predicted_prep_min', 25)
        ->assertJsonPath('data.timing.ready_at', '2026-12-16T09:25:00Z');

    $order = Order::query()->where('code', $this->code)->sole();
    // Travel time is kept: promised = ready + (quoted ETA − prep predicted at checkout).
    expect($order->predicted_prep_min)->toBe(25)
        ->and($order->ready_at?->equalTo(CarbonImmutable::parse('2026-12-16 09:25:00', 'UTC')))->toBeTrue()
        ->and($order->promised_at?->toIso8601ZuluString())->toBe($response->json('data.timing.promised_at'))
        ->and($order->events()->get()->last()?->meta)->toBe(['prep_minutes' => 25])
        ->and($order->promised_at?->greaterThan($order->ready_at))->toBeTrue();
});

it('predicts prep time when the kitchen gives none', function () {
    ($this->status)(['status' => 'accepted'])->assertOk();

    // Burger 10 + 0.5 × fries 5 + 0.25 × 5 for the second fries = 13.75 → 14.
    expect(Order::query()->where('code', $this->code)->sole()->predicted_prep_min)->toBe(14);
});

it('validates prep_minutes', function (array $body) {
    ($this->status)($body)->assertUnprocessable()->assertJsonValidationErrors('prep_minutes');
})->with([
    'zero' => [['status' => 'accepted', 'prep_minutes' => 0]],
    'too long' => [['status' => 'accepted', 'prep_minutes' => 121]],
    'not a number' => [['status' => 'accepted', 'prep_minutes' => 'soon']],
    'not on accept' => [['status' => 'rejected', 'reason' => 'too_busy', 'prep_minutes' => 10]],
]);

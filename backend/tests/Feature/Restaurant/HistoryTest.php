<?php

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00:00', 'UTC'));
    $this->url = "/api/v1/branches/{$this->kit->north->id}/orders/history";
    $this->history = fn (array $query = []) => $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->getJson($this->url.($query === [] ? '' : '?'.http_build_query($query)));
});

it('lists finished orders newest first, 25 a page, with meta', function () {
    foreach (range(1, 30) as $i) {
        $this->kit->order($this->kit->north, ['status' => 'delivered', 'created_at' => now()->subMinutes(200 - $i)]);
    }
    $this->kit->order($this->kit->north, ['status' => 'preparing']);
    $this->kit->order($this->kit->south, ['status' => 'delivered']);

    $first = ($this->history)()->assertOk()
        ->assertJsonCount(25, 'data')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.total', 30);
    $ids = collect($first->json('data'))->pluck('id');
    expect($ids->all())->toBe($ids->sortDesc()->values()->all());

    ($this->history)(['page' => 2])->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('meta.current_page', 2);
});

it('filters by outcome', function () {
    $this->kit->order($this->kit->north, ['status' => 'delivered']);
    $this->kit->order($this->kit->north, ['status' => 'rejected', 'cancel_reason' => 'too_busy']);
    $this->kit->order($this->kit->north, ['status' => 'cancelled_by_customer']);
    $this->kit->order($this->kit->north, ['status' => 'refunded']);

    expect(collect(($this->history)(['status' => 'delivered'])->json('data'))->pluck('status')->all())->toBe(['delivered'])
        ->and(collect(($this->history)(['status' => 'cancelled'])->json('data'))->pluck('status')->sort()->values()->all())
        ->toBe(['cancelled_by_customer', 'rejected'])
        ->and(($this->history)(['status' => 'all'])->json('meta.total'))->toBe(4);
});

it('filters by local dates and by code', function () {
    // 23:59 on the 15th and 00:00 on the 16th in Riyadh.
    $late15 = $this->kit->order($this->kit->north, ['created_at' => CarbonImmutable::parse('2026-12-15 20:59:00', 'UTC')]);
    $early16 = $this->kit->order($this->kit->north, ['created_at' => CarbonImmutable::parse('2026-12-15 21:00:00', 'UTC')]);
    $old = $this->kit->order($this->kit->north, ['created_at' => CarbonImmutable::parse('2026-12-01 12:00:00', 'UTC')]);

    expect(collect(($this->history)(['from' => '2026-12-16', 'to' => '2026-12-16'])->json('data'))->pluck('id')->all())->toBe([$early16->id])
        ->and(collect(($this->history)(['from' => '2026-12-15', 'to' => '2026-12-15'])->json('data'))->pluck('id')->all())->toBe([$late15->id])
        // Default: the last 7 days.
        ->and(($this->history)()->json('meta.total'))->toBe(2)
        ->and(collect(($this->history)(['from' => '2026-11-30', 'q' => strtolower(substr($old->code, 0, 4))])->json('data'))->pluck('id')->all())
        ->toBe([$old->id]);
});

it('shows the customer to staff in history rows', function () {
    $this->kit->order($this->kit->north);

    ($this->history)()->assertOk()
        ->assertJsonPath('data.0.customer.orders_count', 0)
        ->assertJsonPath('data.0.driver', null)
        ->assertJsonStructure(['data' => [['customer' => ['name', 'phone_last4', 'orders_count'], 'elapsed' => ['since_placed_sec', 'late_by_sec'], 'items', 'timeline']]]);
});

it('validates the filters', function (array $query, string $field) {
    ($this->history)($query)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'bad from' => [['from' => '16-12-2026'], 'from'],
    'to before from' => [['from' => '2026-12-10', 'to' => '2026-12-01'], 'to'],
    'bad status' => [['status' => 'pending'], 'status'],
    'range too long' => [['from' => '2026-01-01', 'to' => '2026-12-01'], 'from'],
    'bad page' => [['page' => 0], 'page'],
]);

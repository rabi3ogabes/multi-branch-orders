<?php

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 18:00:00', 'UTC')); // 21:00 in Riyadh
    $utc = fn (string $time) => CarbonImmutable::parse('2026-12-16 '.$time, 'UTC');
    $north = $this->kit->north;

    // Hour 12 (Riyadh): two delivered orders, one on time, one late.
    $this->kit->order($north, ['total' => 5000, 'payment_method' => 'cash', 'created_at' => $utc('09:10'),
        'ready_at' => $utc('09:30'), 'ready_actual_at' => $utc('09:28'), 'actual_prep_min' => 12]);
    $this->kit->order($north, ['type' => 'pickup', 'total' => 3000, 'payment_method' => 'card', 'payment_status' => 'paid', 'created_at' => $utc('09:40'),
        'ready_at' => $utc('09:55'), 'ready_actual_at' => $utc('10:00'), 'actual_prep_min' => 14]);
    // Hour 13: cancelled. Hour 14: refunded. Hour 15: pickup cash still open.
    $this->kit->order($north, ['status' => 'cancelled_by_customer', 'total' => 2000, 'created_at' => $utc('10:00')]);
    $this->kit->order($north, ['status' => 'refunded', 'total' => 4200, 'payment_method' => 'card', 'created_at' => $utc('11:00')]);
    $this->kit->order($north, ['status' => 'pending_acceptance', 'type' => 'pickup', 'total' => 3500, 'created_at' => $utc('12:00')]);
    // Hour 18: delivered, late.
    $this->kit->order($north, ['total' => 4000, 'payment_method' => 'cash', 'created_at' => $utc('15:05'),
        'ready_at' => $utc('15:20'), 'ready_actual_at' => $utc('15:30'), 'actual_prep_min' => 16]);

    // Outside the local day, or another branch: never counted.
    $this->kit->order($north, ['total' => 9900, 'created_at' => CarbonImmutable::parse('2026-12-15 20:59:00', 'UTC')]);
    $this->kit->order($north, ['total' => 9900, 'created_at' => $utc('21:00')]);
    $this->kit->order($this->kit->south, ['total' => 9900, 'created_at' => $utc('10:00')]);
});

it('reports the day’s KPIs in the branch’s timezone', function () {
    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->getJson("/api/v1/branches/{$this->kit->north->id}/kpis?date=2026-12-16")
        ->assertOk()
        ->assertExactJson(['data' => [
            'date' => '2026-12-16',
            'orders' => 6,
            'completed' => 3,
            'cancelled' => 1,
            'revenue' => 12000,
            'avg_ticket' => 4000,
            'avg_prep_min' => 14.0,
            'late_percent' => 66.7,
            'rating' => null,
            'by_hour' => [
                ['hour' => 12, 'orders' => 2, 'revenue' => 8000],
                ['hour' => 13, 'orders' => 1, 'revenue' => 0],
                ['hour' => 14, 'orders' => 1, 'revenue' => 0],
                ['hour' => 15, 'orders' => 1, 'revenue' => 0],
                ['hour' => 18, 'orders' => 1, 'revenue' => 4000],
            ],
            'currency' => 'SAR',
        ]]);
});

it('defaults to today in the branch’s timezone', function () {
    // 21:00 UTC on the 16th is already the 17th in Riyadh.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 21:30:00', 'UTC'));

    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->getJson("/api/v1/branches/{$this->kit->north->id}/kpis")
        ->assertOk()
        ->assertJsonPath('data.date', '2026-12-17')
        ->assertJsonPath('data.orders', 1)
        ->assertJsonPath('data.avg_prep_min', 0.0)
        ->assertJsonPath('data.late_percent', 0.0);
});

it('summarises the shift’s cash', function () {
    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->getJson("/api/v1/branches/{$this->kit->north->id}/cash-summary?date=2026-12-16")
        ->assertOk()
        ->assertExactJson(['data' => [
            'date' => '2026-12-16',
            'currency' => 'SAR',
            'cash' => ['orders' => 2, 'amount' => 9000],
            'card' => ['orders' => 1, 'amount' => 3000],
            'refunds' => ['orders' => 1, 'amount' => 4200],
            'pickup_cash_to_collect' => 3500,
        ]]);
});

it('validates the date', function (string $path) {
    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->getJson("/api/v1/branches/{$this->kit->north->id}/{$path}?date=yesterday")
        ->assertUnprocessable()->assertJsonValidationErrors('date');
})->with(['kpis', 'cash-summary']);

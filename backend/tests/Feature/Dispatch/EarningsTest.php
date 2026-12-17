<?php

use App\Domain\Dispatch\EarningsCalculator;
use App\Domain\Dispatch\EarningsReport;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Models\DriverEarning;
use App\Domain\Drivers\Models\DriverShift;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->calc = app(EarningsCalculator::class);
});

it('pays base + per_km × distance + per extra order', function () {
    // 08:00 Riyadh, off-peak.
    $at = CarbonImmutable::parse('2026-12-16 05:00:00', 'UTC');

    expect($this->calc->breakdown($this->kit->north, 2, 4.2, $at))
        ->toBe(['base' => 500, 'distance' => 630, 'per_order' => 300])
        ->and($this->calc->total($this->kit->north, 1, 3.0, $at))->toBe(500 + 450);
});

it('adds the peak bonus by the branch\'s local clock', function () {
    // 09:30 UTC is 12:30 in Riyadh.
    $lunch = CarbonImmutable::parse('2026-12-16 09:30:00', 'UTC');
    expect($this->calc->breakdown($this->kit->north, 1, 1.0, $lunch))->toMatchArray(['peak_bonus' => 400]);

    // 12:30 UTC is 15:30 in Riyadh: no bonus, though it is lunch time in UTC terms.
    expect($this->calc->breakdown($this->kit->north, 1, 1.0, CarbonImmutable::parse('2026-12-16 12:30:00', 'UTC')))
        ->not->toHaveKey('peak_bonus');
});

it('reads pay settings per brand', function () {
    $this->kit->setting('driver_pay.base', 700);
    $this->kit->setting('driver_pay.per_km', 100);
    $this->kit->setting('driver_pay.peak_hours', '05-06');
    $at = CarbonImmutable::parse('2026-12-16 02:15:00', 'UTC'); // 05:15 Riyadh

    expect($this->calc->breakdown($this->kit->north, 1, 2.5, $at))->toBe(['base' => 700, 'distance' => 250, 'peak_bonus' => 400]);
});

it('reports today and this week (from Sunday) in the company timezone', function () {
    $driver = $this->kit->driver();
    // Wednesday 2026-12-16, 22:30 Riyadh.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 19:30:00', 'UTC'));
    $trip = fn (string $utc, int $earnings) => Trip::query()->create([
        'company_id' => $this->kit->company->id, 'branch_id' => $this->kit->north->id, 'driver_id' => $driver->id,
        'status' => TripStatus::Completed, 'search_radius_km' => 5, 'dispatch_at' => $utc, 'completed_at' => $utc, 'distance_km' => 3.5, 'earnings' => $earnings,
    ]);
    $earn = fn (Trip $trip, string $type, int $amount) => DriverEarning::query()->create([
        'driver_id' => $driver->id, 'company_id' => $this->kit->company->id, 'trip_id' => $trip->id, 'type' => $type, 'amount' => $amount, 'earned_at' => $trip->completed_at,
    ]);

    $today = $trip('2026-12-16 18:00:00', 1350);           // Wed 21:00 Riyadh
    $earn($today, 'base', 500);
    $earn($today, 'distance', 450);
    $earn($today, 'peak_bonus', 400);
    $sunday = $trip('2026-12-12 21:30:00', 800);           // Sun 00:30 Riyadh (Sat 21:30 UTC)
    $earn($sunday, 'base', 500);
    $earn($sunday, 'distance', 300);
    $lastWeek = $trip('2026-12-12 20:30:00', 900);         // Sat 23:30 Riyadh: last week
    $earn($lastWeek, 'base', 900);

    DriverShift::query()->whereKey($driver->current_shift_id)->update(['started_at' => '2026-12-16 17:30:00']);

    $report = app(EarningsReport::class)->for($driver->refresh(), EarningsReport::TODAY);
    expect($report)->toMatchArray([
        'total' => 1350, 'trips_count' => 1, 'online_minutes' => 120, 'currency' => 'SAR',
        'from' => '2026-12-15T21:00:00Z', 'to' => '2026-12-16T21:00:00Z',
    ])->and($report['by_type'])->toBe(['base' => 500, 'distance' => 450, 'per_order' => 0, 'peak_bonus' => 400, 'adjustment' => 0]);

    $this->actingAsApp($driver->user, 'driver')->getJson('/api/v1/driver/earnings?period=week')
        ->assertOk()
        ->assertJsonPath('data.total', 2150)
        ->assertJsonPath('data.trips_count', 2)
        ->assertJsonPath('data.from', '2026-12-12T21:00:00Z')
        ->assertJsonPath('data.trips.0.trip_id', $today->id);
    $this->actingAsApp($driver->user, 'driver')->getJson('/api/v1/driver/earnings?period=year')->assertUnprocessable();
});

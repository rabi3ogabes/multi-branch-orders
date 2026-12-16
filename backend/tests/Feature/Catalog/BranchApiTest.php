<?php

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchHourException;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\ZoneService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Monday 2026-12-14, 16:00 in Riyadh (13:00 UTC).
    $this->travelTo(CarbonImmutable::parse('2026-12-14 13:00', 'UTC'));

    $this->branch = Branch::factory()->create([
        'name_en' => 'Olaya',
        'opening_hours' => [
            'mon' => [['12:00', '15:00'], ['18:00', '01:00']],
            'tue' => [['12:00', '01:00']],
        ],
    ]);
});

it('reports closed between shifts and when it opens next, in UTC', function () {
    $this->getJson("/api/v1/branches/{$this->branch->id}")
        ->assertOk()
        ->assertJsonPath('data.is_open_now', false)
        ->assertJsonPath('data.accepts_orders', false)
        ->assertJsonPath('data.next_opening_at', '2026-12-14T15:00:00Z')
        ->assertJsonPath('data.delivery_zone.type', 'Polygon');
});

it('reports open with its closing time during a past-midnight shift', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 21:30', 'UTC')); // 00:30 Tue Riyadh

    $this->getJson("/api/v1/branches/{$this->branch->id}")
        ->assertJsonPath('data.is_open_now', true)
        ->assertJsonPath('data.accepts_orders', true)
        ->assertJsonPath('data.closes_at', '2026-12-14T22:00:00Z');
});

it('respects holiday exceptions', function () {
    BranchHourException::create(['branch_id' => $this->branch->id, 'date' => '2026-12-15', 'is_closed' => true, 'note' => 'National holiday']);

    // Tuesday noon Riyadh would normally be open.
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'UTC'));

    $this->getJson("/api/v1/branches/{$this->branch->id}")
        ->assertJsonPath('data.is_open_now', false);
});

it('stops taking orders while paused and resumes on its own', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:00', 'UTC')); // 19:00 Riyadh, open
    $this->branch->update(['status' => BranchStatus::Paused, 'paused_until' => now()->addMinutes(20)]);

    $this->getJson("/api/v1/branches/{$this->branch->id}")
        ->assertJsonPath('data.status', 'paused')
        ->assertJsonPath('data.is_open_now', true)
        ->assertJsonPath('data.accepts_orders', false);

    $this->travel(21)->minutes();

    $this->getJson("/api/v1/branches/{$this->branch->id}")
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.accepts_orders', true);
});

it('adds busy minutes only in busy mode', function () {
    $this->branch->update(['status' => BranchStatus::Busy, 'busy_extra_minutes' => 20]);

    $this->getJson("/api/v1/branches/{$this->branch->id}")
        ->assertJsonPath('data.status', 'busy')
        ->assertJsonPath('data.busy_extra_minutes', 20);
});

it('lists active brands and a brand with its branches', function () {
    $brand = $this->branch->brand;
    Brand::factory()->create(['is_active' => false]);

    $this->getJson('/api/v1/brands')->assertOk()->assertJsonCount(1, 'data');

    $this->getJson("/api/v1/brands/{$brand->slug}")
        ->assertOk()
        ->assertJsonPath('data.slug', $brand->slug)
        ->assertJsonPath('data.branches.0.id', $this->branch->id);
});

describe('zones', function () {
    beforeEach(function () {
        $brand = $this->branch->brand;
        // Two branches of one brand ~6 km apart with overlapping 5 km zones.
        $this->north = Branch::factory()->for($brand)->at(24.7700, 46.6500)->create(['slug' => 'north']);
        $this->south = Branch::factory()->for($brand)->at(24.7160, 46.6500)->create(['slug' => 'south']);
        $this->branch->update(['delivery_zone' => null]);
    });

    it('returns covering branches nearest first', function () {
        $this->getJson('/api/v1/zones/lookup?lat=24.7400&lng=46.6500')
            ->assertOk()
            ->assertJsonPath('meta.covered', true)
            ->assertJsonPath('data.0.slug', 'south')
            ->assertJsonPath('data.1.slug', 'north');

        $this->getJson('/api/v1/zones/lookup?lat=24.7700&lng=46.6500')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'north')
            ->assertJsonPath('data.0.distance_km', 0);
    });

    it('says when nobody delivers to a point', function () {
        $this->getJson('/api/v1/zones/lookup?lat=21.4858&lng=39.1925') // Jeddah
            ->assertOk()
            ->assertJsonPath('meta.covered', false)
            ->assertJsonCount(0, 'data');
    });

    it('filters by brand and validates input', function () {
        $this->getJson('/api/v1/zones/lookup?lat=24.74&lng=46.65&brand_id=999999')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/zones/lookup?lat=200&lng=46.65')->assertUnprocessable();
    });

    it('keeps the zone bounding box in sync', function () {
        expect($this->north->zone_min_lat)->toBeLessThan(24.77)
            ->and($this->north->zone_max_lat)->toBeGreaterThan(24.77);

        $this->north->update(['delivery_zone' => null]);
        expect($this->north->fresh()->zone_min_lat)->toBeNull();
    });

    it('uses PostGIS on PostgreSQL and the PHP path elsewhere', function () {
        expect(app(ZoneService::class)->usesPostgis())->toBe(DB::getDriverName() === 'pgsql');
    });
});

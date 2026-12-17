<?php

use App\Domain\Dispatch\Geo;

it('measures great-circle distance', function () {
    // One hundredth of a degree of latitude is ~1.11 km.
    expect(Geo::distanceKm(24.70, 46.70, 24.71, 46.70))->toEqualWithDelta(1.112, 0.002)
        ->and(Geo::distanceKm(24.70, 46.70, 24.70, 46.70))->toBe(0.0);
});

it('gives the initial bearing, 0 = north, clockwise', function () {
    expect(Geo::bearing(24.70, 46.70, 24.80, 46.70))->toEqualWithDelta(0.0, 0.01)
        ->and(Geo::bearing(24.70, 46.70, 24.70, 46.80))->toEqualWithDelta(90.0, 0.1)
        ->and(Geo::bearing(24.70, 46.70, 24.60, 46.70))->toEqualWithDelta(180.0, 0.01)
        ->and(Geo::bearing(24.70, 46.70, 24.70, 46.60))->toEqualWithDelta(270.0, 0.1);
});

it('compares bearings across north', function () {
    expect(Geo::angleBetween(350, 10))->toBe(20.0)
        ->and(Geo::angleBetween(10, 350))->toBe(20.0)
        ->and(Geo::angleBetween(90, 270))->toBe(180.0)
        ->and(Geo::angleBetween(45, 45))->toBe(0.0);
});

it('estimates ETA as km × road factor at the configured speed', function () {
    config(['platform.dispatch.road_factor' => 1.3, 'platform.dispatch.speed_kmh' => 25]);

    // 5 km × 1.3 = 6.5 road km at 25 km/h = 15.6 min.
    expect(Geo::etaSeconds(5.0))->toBe(936)
        ->and(Geo::roadKm(10.0))->toBe(13.0);

    config(['platform.dispatch.road_factor' => 1.0, 'platform.dispatch.speed_kmh' => 30]);
    expect(Geo::etaSeconds(5.0))->toBe(600);
});

it('moves a point along the straight line and stops at the target', function () {
    [$lat, $lng] = Geo::moveTowards(24.70, 46.70, 24.72, 46.70, 1.0);
    expect(Geo::distanceKm(24.70, 46.70, $lat, $lng))->toEqualWithDelta(1.0, 0.001);

    expect(Geo::moveTowards(24.70, 46.70, 24.71, 46.70, 50.0))->toBe([24.71, 46.70]);
});

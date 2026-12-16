<?php

use App\Domain\Branches\Support\GeoJsonPolygon;

$square = ['type' => 'Polygon', 'coordinates' => [[[46.6, 24.6], [46.8, 24.6], [46.8, 24.8], [46.6, 24.8], [46.6, 24.6]]]];

it('finds points inside and outside a polygon', function () use ($square) {
    expect(GeoJsonPolygon::contains($square, 24.7, 46.7))->toBeTrue()
        ->and(GeoJsonPolygon::contains($square, 24.9, 46.7))->toBeFalse()
        ->and(GeoJsonPolygon::contains($square, 24.7, 46.9))->toBeFalse();
});

it('excludes holes', function () use ($square) {
    $withHole = $square;
    $withHole['coordinates'][] = [[46.65, 24.65], [46.75, 24.65], [46.75, 24.75], [46.65, 24.75], [46.65, 24.65]];

    expect(GeoJsonPolygon::contains($withHole, 24.7, 46.7))->toBeFalse()
        ->and(GeoJsonPolygon::contains($withHole, 24.62, 46.62))->toBeTrue();
});

it('builds a closed circle that contains its centre', function () {
    $circle = GeoJsonPolygon::circle(24.7136, 46.6753, 3);

    expect(GeoJsonPolygon::validate($circle))->toBe([])
        ->and(GeoJsonPolygon::contains($circle, 24.7136, 46.6753))->toBeTrue()
        // ~5.5 km north is outside a 3 km zone.
        ->and(GeoJsonPolygon::contains($circle, 24.7636, 46.6753))->toBeFalse();
});

it('rejects invalid zones', function (mixed $zone) {
    expect(GeoJsonPolygon::validate($zone))->not->toBe([]);
})->with([
    'not a polygon' => [['type' => 'Point', 'coordinates' => [46.7, 24.7]]],
    'too few points' => [['type' => 'Polygon', 'coordinates' => [[[46.6, 24.6], [46.8, 24.6], [46.6, 24.6]]]]],
    'open ring' => [['type' => 'Polygon', 'coordinates' => [[[46.6, 24.6], [46.8, 24.6], [46.8, 24.8], [46.6, 24.8]]]]],
    'bad latitude' => [['type' => 'Polygon', 'coordinates' => [[[46.6, 99], [46.8, 24.6], [46.8, 24.8], [46.6, 99]]]]],
    'string' => ['nope'],
]);

it('computes the bounding box', function () use ($square) {
    expect(GeoJsonPolygon::bbox($square))->toBe(['min_lat' => 24.6, 'max_lat' => 24.8, 'min_lng' => 46.6, 'max_lng' => 46.8]);
});

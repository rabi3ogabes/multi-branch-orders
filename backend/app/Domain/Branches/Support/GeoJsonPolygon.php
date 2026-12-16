<?php

namespace App\Domain\Branches\Support;

/**
 * Helpers for the GeoJSON Polygon used as a branch delivery zone.
 * Coordinates are [lng, lat] as GeoJSON requires.
 */
final class GeoJsonPolygon
{
    /**
     * @return list<string> validation errors (empty when valid)
     */
    public static function validate(mixed $geojson): array
    {
        if (! is_array($geojson) || ($geojson['type'] ?? null) !== 'Polygon') {
            return ['The delivery zone must be a GeoJSON Polygon.'];
        }
        $rings = $geojson['coordinates'] ?? null;
        if (! is_array($rings) || $rings === [] || ! is_array($rings[0])) {
            return ['The delivery zone needs at least one ring of coordinates.'];
        }
        $outer = $rings[0];
        if (count($outer) < 4) {
            return ['The delivery zone needs at least 3 corners.'];
        }
        foreach ($outer as $point) {
            if (! is_array($point) || count($point) < 2 || ! is_numeric($point[0]) || ! is_numeric($point[1])
                || abs((float) $point[0]) > 180 || abs((float) $point[1]) > 90) {
                return ['The delivery zone has an invalid coordinate.'];
            }
        }
        if ($outer[0] != end($outer)) {
            return ['The delivery zone ring must be closed (first point = last point).'];
        }

        return [];
    }

    /**
     * Ray-casting point-in-polygon on the outer ring minus any holes.
     * Accurate for city-scale zones (planar approximation).
     *
     * @param  array<string, mixed>  $geojson
     */
    public static function contains(array $geojson, float $lat, float $lng): bool
    {
        /** @var list<list<array{0: float|int, 1: float|int}>> $rings */
        $rings = $geojson['coordinates'] ?? [];
        if ($rings === [] || ! self::ringContains($rings[0], $lat, $lng)) {
            return false;
        }
        foreach (array_slice($rings, 1) as $hole) {
            if (self::ringContains($hole, $lat, $lng)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $geojson
     * @return array{min_lat: float, max_lat: float, min_lng: float, max_lng: float}|null
     */
    public static function bbox(array $geojson): ?array
    {
        /** @var list<array{0: float|int, 1: float|int}> $outer */
        $outer = $geojson['coordinates'][0] ?? [];
        if ($outer === []) {
            return null;
        }
        $lngs = array_map(static fn (array $p): float => (float) $p[0], $outer);
        $lats = array_map(static fn (array $p): float => (float) $p[1], $outer);

        return [
            'min_lat' => min($lats), 'max_lat' => max($lats),
            'min_lng' => min($lngs), 'max_lng' => max($lngs),
        ];
    }

    /**
     * A regular polygon around a centre: handy for seeding and quick zones.
     *
     * @return array{type: string, coordinates: list<list<array{0: float, 1: float}>>}
     */
    public static function circle(float $lat, float $lng, float $radiusKm, int $corners = 24): array
    {
        $points = [];
        $latDelta = $radiusKm / 110.574;
        $lngDelta = $radiusKm / (111.320 * cos(deg2rad($lat)));
        for ($i = 0; $i < $corners; $i++) {
            $angle = 2 * M_PI * $i / $corners;
            $points[] = [round($lng + $lngDelta * cos($angle), 7), round($lat + $latDelta * sin($angle), 7)];
        }
        $points[] = $points[0];

        return ['type' => 'Polygon', 'coordinates' => [$points]];
    }

    /**
     * @param  list<array{0: float|int, 1: float|int}>  $ring
     */
    private static function ringContains(array $ring, float $lat, float $lng): bool
    {
        $inside = false;
        $count = count($ring);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$xi, $yi] = [(float) $ring[$i][0], (float) $ring[$i][1]];
            [$xj, $yj] = [(float) $ring[$j][0], (float) $ring[$j][1]];
            $crosses = ($yi > $lat) !== ($yj > $lat)
                && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi;
            if ($crosses) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}

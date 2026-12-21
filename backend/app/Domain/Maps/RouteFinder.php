<?php

namespace App\Domain\Maps;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The road a courier drives from the branch to the door, for the tracking
 * map: Google's Routes API while a Maps provider is switched on in Settings
 * → Integrations, OpenStreetMap's router (OSRM) otherwise or when Google
 * refuses. One request per pair of points: the answer is cached for a day,
 * and a miss for ten minutes, so a page polling every few seconds never
 * asks again.
 */
final class RouteFinder
{
    public const GOOGLE = 'https://routes.googleapis.com/directions/v2:computeRoutes';

    public const OSRM = 'https://router.project-osrm.org/route/v1/driving/';

    private const TIMEOUT_SECONDS = 5;

    public function between(float $fromLat, float $fromLng, float $toLat, float $toLng): ?Route
    {
        // About a metre: the same branch and door always share one answer.
        $key = sprintf('route:%.5f,%.5f:%.5f,%.5f', $fromLat, $fromLng, $toLat, $toLng);

        // Kept as JSON ('' for "no road found"): the cache stores no objects.
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached === '' ? null : Route::fromJson($cached);
        }

        $route = $this->google($fromLat, $fromLng, $toLat, $toLng) ?? $this->osrm($fromLat, $fromLng, $toLat, $toLng);
        Cache::put(
            $key,
            $route === null ? '' : json_encode($route->toArray(), JSON_THROW_ON_ERROR),
            $route === null ? now()->addMinutes(10) : now()->addDay(),
        );

        return $route;
    }

    private function google(float $fromLat, float $fromLng, float $toLat, float $toLng): ?Route
    {
        $apiKey = config('platform.maps.google.api_key');
        if (config('platform.maps.provider') !== 'google' || ! is_string($apiKey) || $apiKey === '') {
            return null;
        }

        try {
            $response = Http::acceptJson()->timeout(self::TIMEOUT_SECONDS)
                ->withHeaders([
                    'X-Goog-Api-Key' => $apiKey,
                    'X-Goog-FieldMask' => 'routes.polyline.encodedPolyline,routes.distanceMeters,routes.duration',
                    // The key may be restricted to the website.
                    'Referer' => MapTiles::referer(),
                ])
                ->post(self::GOOGLE, [
                    'origin' => ['location' => ['latLng' => ['latitude' => $fromLat, 'longitude' => $fromLng]]],
                    'destination' => ['location' => ['latLng' => ['latitude' => $toLat, 'longitude' => $toLng]]],
                    'travelMode' => 'DRIVE',
                    'regionCode' => 'QA',
                ]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $route = $response->successful() ? $response->json('routes.0') : null;
        $encoded = is_array($route) ? ($route['polyline']['encodedPolyline'] ?? null) : null;
        if (! is_array($route) || ! is_string($encoded) || $encoded === '') {
            return null;
        }
        $points = self::decode($encoded);
        $duration = $route['duration'] ?? '0s';
        $metres = $route['distanceMeters'] ?? 0;

        return count($points) < 2 ? null : new Route(
            $points,
            is_numeric($metres) ? (int) $metres : 0,
            is_string($duration) && is_numeric(rtrim($duration, 's')) ? (int) rtrim($duration, 's') : 0,
            'google',
        );
    }

    private function osrm(float $fromLat, float $fromLng, float $toLat, float $toLng): ?Route
    {
        try {
            $response = Http::acceptJson()->timeout(self::TIMEOUT_SECONDS)
                ->withUserAgent('Sufra delivery tracking (+'.MapTiles::referer().')')
                ->get(self::OSRM.sprintf('%F,%F;%F,%F', $fromLng, $fromLat, $toLng, $toLat), [
                    'overview' => 'full',
                    'geometries' => 'polyline',
                ]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $route = $response->successful() ? $response->json('routes.0') : null;
        $encoded = is_array($route) ? ($route['geometry'] ?? null) : null;
        if (! is_array($route) || ! is_string($encoded) || $encoded === '') {
            return null;
        }
        $points = self::decode($encoded);
        $metres = $route['distance'] ?? 0;
        $seconds = $route['duration'] ?? 0;

        return count($points) < 2 ? null : new Route(
            $points,
            is_numeric($metres) ? (int) round((float) $metres) : 0,
            is_numeric($seconds) ? (int) round((float) $seconds) : 0,
            'osm',
        );
    }

    /**
     * Google's encoded polyline (precision 5), as [lat, lng] pairs.
     *
     * @return list<array{0: float, 1: float}>
     */
    public static function decode(string $encoded): array
    {
        $points = [];
        $index = 0;
        $lat = 0;
        $lng = 0;
        $length = strlen($encoded);

        while ($index < $length) {
            foreach (['lat', 'lng'] as $axis) {
                $shift = 0;
                $result = 0;
                do {
                    if ($index >= $length) {
                        return $points;
                    }
                    $byte = ord($encoded[$index++]) - 63;
                    $result |= ($byte & 0x1F) << $shift;
                    $shift += 5;
                } while ($byte >= 0x20);
                $delta = ($result & 1) !== 0 ? ~($result >> 1) : ($result >> 1);
                if ($axis === 'lat') {
                    $lat += $delta;
                } else {
                    $lng += $delta;
                }
            }
            $points[] = [$lat / 1e5, $lng / 1e5];
        }

        return $points;
    }
}

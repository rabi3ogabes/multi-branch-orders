<?php

namespace App\Domain\Marketing\Triggers\Weather;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as Http;
use Throwable;

/**
 * Open-Meteo (free, no API key): current precipitation (mm, last hour) and
 * WMO weather code. Answers are cached for 30 minutes per point rounded to
 * two decimals (~1 km), so every branch of a city shares one call; failures
 * are cached for 5 minutes and read as "unknown".
 */
final class OpenMeteoWeather implements WeatherProvider
{
    public const URL = 'https://api.open-meteo.com/v1/forecast';

    public const TTL_MINUTES = 30;

    public function __construct(
        private readonly Http $http,
        private readonly Cache $cache,
    ) {}

    public function current(float $lat, float $lng): ?WeatherNow
    {
        $lat = round($lat, 2);
        $lng = round($lng, 2);
        $key = 'weather:open-meteo:'.$lat.':'.$lng;

        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return $cached === [] ? null : WeatherNow::fromArray($cached);
        }

        $weather = $this->fetch($lat, $lng);
        $this->cache->put($key, $weather?->toArray() ?? [], now()->addMinutes($weather === null ? 5 : self::TTL_MINUTES));

        return $weather;
    }

    private function fetch(float $lat, float $lng): ?WeatherNow
    {
        try {
            $response = $this->http->timeout(5)->acceptJson()->get(self::URL, [
                'latitude' => $lat,
                'longitude' => $lng,
                'current' => 'precipitation,weather_code',
            ]);
        } catch (Throwable) {
            return null;
        }

        $current = $response->successful() ? $response->json('current') : null;
        if (! is_array($current) || ! is_numeric($current['precipitation'] ?? null)) {
            return null;
        }

        return new WeatherNow(
            (float) $current['precipitation'],
            is_numeric($current['weather_code'] ?? null) ? (int) $current['weather_code'] : null,
        );
    }
}

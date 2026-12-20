<?php

namespace App\Domain\Maps;

use App\Domain\Integrations\Drivers\GoogleMapsDriver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The tiles every map draws: Google's (Map Tiles API) while a Maps provider
 * is switched on in Settings → Integrations, OpenStreetMap otherwise. A
 * Google tile session lasts about two weeks, so one is made per language and
 * light/dark style and cached until shortly before it expires. When Google
 * refuses (a wrong or restricted key), the maps fall back to OpenStreetMap
 * and the next try waits five minutes.
 */
final class MapTiles
{
    public const GOOGLE_TILES = 'https://tile.googleapis.com/v1/2dtiles/{z}/{x}/{y}';

    private const RETRY_AFTER_SECONDS = 300;

    /**
     * @return array{provider: string, tiles: string, tiles_dark: string|null, attribution: string, max_zoom: int}
     */
    public function forLocale(string $locale): array
    {
        return $this->google($locale) ?? $this->openStreetMap();
    }

    /**
     * What the apps need to draw a map (GET /map-tiles), attribution as text.
     *
     * @return array{provider: string, url: string, url_dark: string|null, attribution: string, max_zoom: int, referer: string}
     */
    public function forApps(string $locale): array
    {
        $tiles = $this->forLocale($locale);

        return [
            'provider' => $tiles['provider'],
            'url' => $tiles['tiles'],
            'url_dark' => $tiles['tiles_dark'],
            'attribution' => trim(html_entity_decode(strip_tags($tiles['attribution']), ENT_QUOTES | ENT_HTML5)),
            'max_zoom' => $tiles['max_zoom'],
            'referer' => self::referer(),
        ];
    }

    /**
     * The body of a createSession request. Terrain needs the road layer on
     * top, and satellite gets it too so streets keep their names. Road maps
     * hide other businesses' pins: a delivery map should not advertise them.
     *
     * @return array<string, mixed>
     */
    public static function sessionBody(string $mapType, string $locale, bool $dark = false): array
    {
        $type = in_array($mapType, ['roadmap', 'satellite', 'terrain'], true) ? $mapType : 'roadmap';
        $body = [
            'mapType' => $type,
            'language' => str_starts_with($locale, 'ar') ? 'ar' : 'en',
            'region' => 'QA',
            'scale' => 'scaleFactor2x',
            'highDpi' => true,
        ];

        if ($type !== 'roadmap') {
            $body['layerTypes'] = ['layerRoadmap'];

            return $body;
        }

        $body['styles'] = [
            ['featureType' => 'poi.business', 'stylers' => [['visibility' => 'off']]],
            ...($dark ? self::DARK_STYLE : []),
        ];

        return $body;
    }

    /** The address Google checks a key restricted to this site against. */
    public static function referer(): string
    {
        $url = config('app.url');

        return rtrim(is_string($url) ? $url : '', '/').'/';
    }

    /**
     * @return array{provider: string, tiles: string, tiles_dark: string|null, attribution: string, max_zoom: int}|null
     */
    private function google(string $locale): ?array
    {
        $key = config('platform.maps.google.api_key');
        $type = config('platform.maps.google.map_type');

        if (config('platform.maps.provider') !== 'google' || ! is_string($key) || $key === '') {
            return null;
        }

        $type = is_string($type) ? $type : 'roadmap';
        $light = $this->session($key, $type, $locale, false);

        if ($light === null) {
            return null;
        }

        // Only the road map has a dark style; photos stay as they are.
        $dark = $type === 'roadmap' ? $this->session($key, $type, $locale, true) : $light;

        return [
            'provider' => 'google',
            'tiles' => $this->url($light, $key),
            'tiles_dark' => $dark === null ? null : $this->url($dark, $key),
            'attribution' => 'Map data &copy; '.now()->year.' Google',
            'max_zoom' => 20,
        ];
    }

    /**
     * @return array{provider: string, tiles: string, tiles_dark: string|null, attribution: string, max_zoom: int}
     */
    private function openStreetMap(): array
    {
        $tiles = config('platform.maps.tiles');
        $dark = config('platform.maps.tiles_dark');
        $attribution = config('platform.maps.attribution');

        return [
            'provider' => 'osm',
            'tiles' => is_string($tiles) && $tiles !== '' ? $tiles : 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            'tiles_dark' => is_string($dark) && $dark !== '' ? $dark : null,
            'attribution' => is_string($attribution) ? $attribution : '',
            'max_zoom' => 19,
        ];
    }

    private function url(string $session, string $key): string
    {
        return self::GOOGLE_TILES.'?session='.rawurlencode($session).'&key='.rawurlencode($key);
    }

    private function session(string $key, string $type, string $locale, bool $dark): ?string
    {
        $body = self::sessionBody($type, $locale, $dark);
        $cacheKey = 'map-tiles.google.'.sha1($key.'|'.json_encode($body));

        try {
            $cached = Cache::get($cacheKey);
        } catch (Throwable) {
            $cached = null;
        }

        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        try {
            $response = Http::acceptJson()->timeout(8)
                ->withHeaders(['Referer' => self::referer()])
                ->post(GoogleMapsDriver::TILE_SESSION_URL.'?key='.rawurlencode($key), $body);
            $session = $response->successful() ? $response->json('session') : null;
            $expiry = $response->json('expiry');
        } catch (Throwable) {
            $session = null;
            $expiry = null;
        }

        if (! is_string($session) || $session === '') {
            $this->remember($cacheKey, '', self::RETRY_AFTER_SECONDS);

            return null;
        }

        // Renewed a day before Google retires it.
        $expiresAt = is_numeric($expiry) ? (int) $expiry : 0;
        $this->remember($cacheKey, $session, $expiresAt > 0 ? max(self::RETRY_AFTER_SECONDS, $expiresAt - time() - 86400) : 86400);

        return $session;
    }

    private function remember(string $key, string $value, int $seconds): void
    {
        try {
            Cache::put($key, $value, $seconds);
        } catch (Throwable) {
            // No cache: the next map simply asks Google again.
        }
    }

    /** A quiet night style in the panel's own greys. */
    private const DARK_STYLE = [
        ['elementType' => 'geometry', 'stylers' => [['color' => '#1d2228']]],
        ['elementType' => 'labels.text.fill', 'stylers' => [['color' => '#9aa3ad']]],
        ['elementType' => 'labels.text.stroke', 'stylers' => [['color' => '#1d2228']]],
        ['elementType' => 'labels.icon', 'stylers' => [['saturation' => -80], ['lightness' => -30]]],
        ['featureType' => 'administrative', 'elementType' => 'geometry', 'stylers' => [['color' => '#3a424b']]],
        ['featureType' => 'poi', 'elementType' => 'geometry', 'stylers' => [['color' => '#232930']]],
        ['featureType' => 'poi.park', 'elementType' => 'geometry', 'stylers' => [['color' => '#1f2a24']]],
        ['featureType' => 'road', 'elementType' => 'geometry', 'stylers' => [['color' => '#2e353d']]],
        ['featureType' => 'road.highway', 'elementType' => 'geometry', 'stylers' => [['color' => '#3c444d']]],
        ['featureType' => 'road', 'elementType' => 'labels.text.fill', 'stylers' => [['color' => '#b3bbc4']]],
        ['featureType' => 'transit', 'elementType' => 'geometry', 'stylers' => [['color' => '#283038']]],
        ['featureType' => 'water', 'elementType' => 'geometry', 'stylers' => [['color' => '#0f1820']]],
        ['featureType' => 'water', 'elementType' => 'labels.text.fill', 'stylers' => [['color' => '#5b6b7a']]],
    ];
}

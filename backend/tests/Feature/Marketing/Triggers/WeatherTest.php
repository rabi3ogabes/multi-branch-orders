<?php

use App\Domain\Marketing\Triggers\Weather\OpenMeteoWeather;
use Illuminate\Support\Facades\Http;

it('reads current rain from Open-Meteo and caches it for half an hour', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(['current' => ['precipitation' => 1.6, 'weather_code' => 61]])]);
    $weather = app(OpenMeteoWeather::class);

    $now = $weather->current(24.70012, 46.70044);
    $weather->current(24.7049, 46.7041); // same 2-decimal cell

    expect($now?->precipitationMm)->toBe(1.6)->and($now?->weatherCode)->toBe(61);
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'latitude=24.7') && str_contains($request->url(), 'current=precipitation%2Cweather_code'));
});

it('answers unknown when Open-Meteo fails', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response('down', 503)]);

    expect(app(OpenMeteoWeather::class)->current(21.5, 39.2))->toBeNull();
});

<?php

use App\Domain\Integrations\Integrations;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Maps\MapTiles;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\World;

uses(RefreshDatabase::class);

function switchOnGoogleMaps(string $mapType = 'roadmap'): void
{
    Integration::create([
        'channel' => 'maps', 'driver' => 'google_maps', 'name' => 'Google',
        'settings' => ['api_key' => 'AIza-test-key', 'map_type' => $mapType], 'is_active' => true,
    ]);
    app(Integrations::class)->apply();
}

function fakeTileSessions(): void
{
    $count = 0;
    Http::fake(['tile.googleapis.com/v1/createSession*' => function () use (&$count) {
        $count++;

        return Http::response(['session' => "session-{$count}", 'expiry' => (string) CarbonImmutable::now()->addDays(14)->timestamp]);
    }]);
}

it('serves OpenStreetMap while no Maps provider is switched on', function () {
    Http::fake();

    $this->getJson('/api/v1/map-tiles?lang=ar')
        ->assertOk()
        ->assertJsonPath('data.provider', 'osm')
        ->assertJsonPath('data.url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png')
        ->assertJsonPath('data.attribution', '© OpenStreetMap contributors')
        ->assertJsonPath('data.max_zoom', 19);

    Http::assertNothingSent();
});

it('serves Google tiles in the asked language once a Maps provider is on', function () {
    fakeTileSessions();
    switchOnGoogleMaps();

    $data = $this->getJson('/api/v1/map-tiles?lang=ar')->assertOk()->json('data');

    expect($data['provider'])->toBe('google')
        ->and($data['url'])->toBe('https://tile.googleapis.com/v1/2dtiles/{z}/{x}/{y}?session=session-1&key=AIza-test-key')
        ->and($data['url_dark'])->toContain('session=session-2')
        ->and($data['attribution'])->toContain('Google')
        ->and($data['referer'])->toBe(rtrim(config('app.url'), '/').'/');

    Http::assertSent(fn (Request $request) => $request['language'] === 'ar'
        && $request['region'] === 'QA'
        && $request['mapType'] === 'roadmap'
        && $request->hasHeader('Referer', MapTiles::referer())
        && $request['styles'][0] === ['featureType' => 'poi.business', 'stylers' => [['visibility' => 'off']]]);
});

it('makes a session once per language and style, then reuses it', function () {
    fakeTileSessions();
    switchOnGoogleMaps();

    $this->getJson('/api/v1/map-tiles?lang=en')->assertOk();
    $this->getJson('/api/v1/map-tiles?lang=en')->assertOk();
    Http::assertSentCount(2); // light + dark

    $this->getJson('/api/v1/map-tiles?lang=ar')->assertOk();
    Http::assertSentCount(4);
});

it('puts street names over satellite and terrain, with no dark copy', function () {
    fakeTileSessions();
    switchOnGoogleMaps('terrain');

    $data = $this->getJson('/api/v1/map-tiles')->assertOk()->json('data');

    expect($data['url'])->toBe($data['url_dark']);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['mapType'] === 'terrain' && $request['layerTypes'] === ['layerRoadmap']);
});

it('falls back to OpenStreetMap when Google refuses the key, and waits before asking again', function () {
    Http::fake(['tile.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid.']], 400)]);
    switchOnGoogleMaps();

    $this->getJson('/api/v1/map-tiles')->assertOk()->assertJsonPath('data.provider', 'osm');
    $this->getJson('/api/v1/map-tiles')->assertOk()->assertJsonPath('data.provider', 'osm');

    Http::assertSentCount(1);
});

it('draws the control tower on Google tiles too', function () {
    fakeTileSessions();
    switchOnGoogleMaps();
    Filament::setCurrentPanel('admin');
    $world = World::build();

    $this->actingAs($world->hq)->get('/admin/control-tower')
        ->assertOk()
        ->assertSee('session-1', false)
        ->assertSee('Google', false);
});

<?php

use App\Domain\Maps\RouteFinder;
use App\Domain\Orders\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->order = $this->kit->deliveryOrder($this->kit->north, overrides: [
        'tracking_token' => Order::newTrackingToken(),
        'status' => 'preparing',
    ]);
    $this->route = fn (?string $token) => $this->getJson('/api/v1/track/'.$this->order->code.'/route'.($token === null ? '' : '?k='.$token));
});

it('decodes an encoded polyline', function () {
    // Google's documented example.
    expect(RouteFinder::decode('_p~iF~ps|U_ulLnnqC_mqNvxq`@'))
        ->toBe([[38.5, -120.2], [40.7, -120.95], [43.252, -126.453]]);
});

it('answers the road from the branch to the door, from OpenStreetMap without a Google key', function () {
    config(['platform.maps.provider' => 'osm']);
    Http::fake([
        'router.project-osrm.org/*' => Http::response(['routes' => [[
            'geometry' => '_p~iF~ps|U_ulLnnqC_mqNvxq`@',
            'distance' => 4120.6,
            'duration' => 512.2,
        ]]]),
    ]);

    $data = ($this->route)($this->order->tracking_token)->assertOk()->json('data');

    expect($data['provider'])->toBe('osm')
        ->and($data['metres'])->toBe(4121)
        ->and($data['seconds'])->toBe(512)
        ->and($data['points'])->toHaveCount(3);
    Http::assertSentCount(1);

    // Asked once: the second visit reads the cache.
    ($this->route)($this->order->tracking_token)->assertOk();
    Http::assertSentCount(1);
});

it('asks Google first while a Maps provider is on', function () {
    config(['platform.maps.provider' => 'google', 'platform.maps.google.api_key' => 'test-key']);
    Http::fake([
        'routes.googleapis.com/*' => Http::response(['routes' => [[
            'polyline' => ['encodedPolyline' => '_p~iF~ps|U_ulLnnqC_mqNvxq`@'],
            'distanceMeters' => 3900,
            'duration' => '480s',
        ]]]),
    ]);

    expect(($this->route)($this->order->tracking_token)->assertOk()->json('data'))
        ->toMatchArray(['provider' => 'google', 'metres' => 3900, 'seconds' => 480]);
    Http::assertSent(fn ($request) => $request->hasHeader('X-Goog-Api-Key', 'test-key'));
});

it('falls back to OpenStreetMap when Google refuses, and answers null when nobody finds a road', function () {
    config(['platform.maps.provider' => 'google', 'platform.maps.google.api_key' => 'test-key']);
    Http::fake([
        'routes.googleapis.com/*' => Http::response(['error' => ['status' => 'PERMISSION_DENIED']], 403),
        'router.project-osrm.org/*' => Http::response(['code' => 'NoRoute', 'routes' => []]),
    ]);

    expect(($this->route)($this->order->tracking_token)->assertOk()->json('data'))->toBeNull();
});

it('answers 404 without the right token', function () {
    Http::fake();

    ($this->route)(null)->assertNotFound();
    ($this->route)('wrong')->assertNotFound();
    Http::assertNothingSent();
});

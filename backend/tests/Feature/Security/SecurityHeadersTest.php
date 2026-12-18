<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('hardens every kind of response', function (string $url) {
    $response = $this->get($url);

    foreach (SecurityHeaders::HEADERS as $name => $value) {
        $response->assertHeader($name, $value);
    }
    $response->assertHeaderMissing('Strict-Transport-Security');
})->with([
    'customer web app' => '/',
    'admin sign-in' => '/admin/login',
    'API' => '/api/v1/health',
    'branded 404' => '/no-such-page',
]);

it('keeps a header a controller set on purpose', function () {
    Route::get('/_test/framed', fn () => response('ok')->header('X-Frame-Options', 'DENY'));

    $this->get('/_test/framed')->assertHeader('X-Frame-Options', 'DENY');
});

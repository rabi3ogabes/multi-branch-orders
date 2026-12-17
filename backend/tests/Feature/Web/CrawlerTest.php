<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.url' => 'https://order.example.test', 'app.name' => 'Platter']);
});

it('lists the food court and active brands in both languages with alternates', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'UTC'));
    $brand = Brand::factory()->create(['slug' => 'burger-house']);
    Brand::factory()->create(['slug' => 'hidden-kitchen', 'is_active' => false]);

    // A menu edit later moves the brand's lastmod.
    $this->travelTo(CarbonImmutable::parse('2026-12-10 08:30', 'UTC'));
    Product::factory()->create(['category_id' => Category::factory()->create(['brand_id' => $brand->id])->id]);

    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

    $xml = simplexml_load_string((string) $response->getContent());
    expect($xml)->not->toBeFalse();
    $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $xml->registerXPathNamespace('xhtml', 'http://www.w3.org/1999/xhtml');

    $locs = array_map('strval', $xml->xpath('//s:url/s:loc'));
    expect($locs)->toBe([
        'https://order.example.test/?lang=ar',
        'https://order.example.test/?lang=en',
        'https://order.example.test/b/burger-house?lang=ar',
        'https://order.example.test/b/burger-house?lang=en',
    ]);

    $brandEntry = $xml->xpath('//s:url[s:loc="https://order.example.test/b/burger-house?lang=en"]')[0];
    $brandEntry->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $brandEntry->registerXPathNamespace('xhtml', 'http://www.w3.org/1999/xhtml');
    expect((string) $brandEntry->xpath('s:lastmod')[0])->toBe('2026-12-10T08:30:00+00:00');

    $links = [];
    foreach ($brandEntry->xpath('xhtml:link') as $link) {
        expect((string) $link['rel'])->toBe('alternate');
        $links[(string) $link['hreflang']] = (string) $link['href'];
    }
    expect($links)->toBe([
        'ar' => 'https://order.example.test/b/burger-house?lang=ar',
        'en' => 'https://order.example.test/b/burger-house?lang=en',
        'x-default' => 'https://order.example.test/b/burger-house',
    ]);

    expect((string) $response->getContent())->not->toContain('hidden-kitchen');
});

it('still answers with a valid sitemap when there are no brands', function () {
    $xml = simplexml_load_string((string) $this->get('/sitemap.xml')->assertOk()->getContent());

    expect($xml)->not->toBeFalse()->and($xml->url)->toHaveCount(2);
});

it('tells crawlers to skip private screens and where the sitemap is', function () {
    $response = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

    $lines = explode("\n", trim((string) $response->getContent()));
    expect($lines)->toContain('User-agent: *')
        ->toContain('Allow: /')
        ->toContain('Sitemap: https://order.example.test/sitemap.xml');

    foreach (['/t/', '/orders', '/checkout', '/wallet', '/account', '/admin', '/api'] as $path) {
        expect($lines)->toContain('Disallow: '.$path);
    }
});

it('answers 404 for the push worker while web push is unconfigured', function () {
    config(['platform.push.web' => ['api_key' => null, 'project_id' => null, 'sender_id' => null, 'app_id' => null]]);
    $this->get('/firebase-messaging-sw.js')->assertNotFound();

    // Half a configuration is still unconfigured.
    config(['platform.push.web' => ['api_key' => 'k', 'project_id' => 'p', 'sender_id' => '', 'app_id' => 'a']]);
    $this->get('/firebase-messaging-sw.js')->assertNotFound();
});

it('generates the push worker from configuration', function () {
    config(['platform.push.web' => [
        'api_key' => 'test-api-key',
        'project_id' => 'test-project',
        'sender_id' => '1234567890',
        'app_id' => '1:1234567890:web:abc123',
        'sdk_version' => '10.14.1',
    ]]);

    $response = $this->get('/firebase-messaging-sw.js')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
        ->assertHeader('Service-Worker-Allowed', '/');

    expect((string) $response->getContent())
        ->toContain("importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-app-compat.js');")
        ->toContain("importScripts('https://www.gstatic.com/firebasejs/10.14.1/firebase-messaging-compat.js');")
        ->toContain('firebase.initializeApp({"apiKey":"test-api-key","projectId":"test-project","messagingSenderId":"1234567890","appId":"1:1234567890:web:abc123"});')
        ->toContain('messaging.onBackgroundMessage(')
        ->toContain('self.registration.showNotification(')
        ->toContain("addEventListener('notificationclick'");
});

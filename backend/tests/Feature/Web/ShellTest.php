<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Seo\AppShell;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.url' => 'https://order.example.test', 'app.name' => 'Platter']);
});

/**
 * Runs $test with a stand-in Flutter build in public/, removing it after.
 * Skips when a real build is deployed there: it is never touched.
 */
function withFakeFlutterBuild(Closure $test): void
{
    $path = public_path('flutter_bootstrap.js');
    if (file_exists($path)) {
        test()->markTestSkipped('A real Flutter build is deployed in public/.');
    }

    $commit = public_path('build-commit.txt');
    $hadCommit = file_exists($commit);
    file_put_contents($path, "/* test stand-in */\n");
    if (! $hadCommit) {
        file_put_contents($commit, "abc1234\n");
    }
    try {
        $test();
    } finally {
        @unlink($path);
        if (! $hadCommit) {
            @unlink($commit);
        }
    }
}

it('renders the food court with every active brand', function () {
    Brand::factory()->create(['slug' => 'burger-house', 'name_en' => 'Burger House', 'name_ar' => 'بيت البرجر', 'tagline_en' => 'Flame-grilled']);
    Brand::factory()->create(['slug' => 'gone', 'name_en' => 'Gone Grill', 'is_active' => false]);

    $html = (string) $this->get('/?lang=en')->assertOk()->getContent();

    expect($html)
        ->toContain('<html lang="en" dir="ltr"')
        ->toContain('<title>Platter · Order from your favourite restaurants</title>')
        ->toContain('<meta name="description" content="Order from Platter restaurants')
        ->toContain('<link rel="canonical" href="https://order.example.test/?lang=en">')
        ->toContain('<link rel="alternate" hreflang="x-default" href="https://order.example.test/">')
        ->toContain('<meta property="og:title" content="Platter · Order from your favourite restaurants">')
        ->toContain('<meta property="og:image" content="https://order.example.test/brand/sufra-share.jpg">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">')
        ->toContain('href="https://order.example.test/b/burger-house?lang=en"')
        ->toContain('Flame-grilled')
        ->not->toContain('Gone Grill');

    preg_match('#<script type="application/ld\+json">(.+?)</script>#s', $html, $m);
    $graph = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];
    expect($graph[0]['@type'])->toBe('WebSite')
        ->and($graph[1]['itemListElement'][0])->toBe([
            '@type' => 'ListItem', 'position' => 1, 'name' => 'Burger House',
            'url' => 'https://order.example.test/b/burger-house?lang=en',
        ]);

    expect((string) $this->get('/', ['Accept-Language' => ''])->getContent())
        ->toContain('<html lang="ar" dir="rtl"')
        ->toContain('بيت البرجر');
});

it('shows a new brand on the food court right away despite the page cache', function () {
    $this->get('/?lang=en')->assertOk()->assertSee('Our restaurants are getting ready');

    Brand::factory()->create(['name_en' => 'Fresh Falafel']);

    $this->get('/?lang=en')->assertSee('Fresh Falafel');
});

it('serves the shell without a Flutter build, noting it in a comment', function () {
    if (file_exists(public_path('flutter_bootstrap.js'))) {
        $this->markTestSkipped('A real Flutter build is deployed in public/.');
    }

    $html = (string) $this->get('/?lang=en')->assertOk()->getContent();

    expect($html)
        ->toContain('<div id="app"></div>')
        ->toContain("<!-- The customer app isn't built yet")
        ->not->toContain('flutter_bootstrap.js"')
        ->not->toContain('rel="preconnect"');
});

it('loads the Flutter bootstrap, deferred and after the content, once the app is built', function () {
    withFakeFlutterBuild(function () {
        $html = (string) $this->get('/?lang=en')->assertOk()->getContent();

        expect($html)
            // Versioned by the build, so a new build never loads from a stale cache.
            ->toContain('<script src="/flutter_bootstrap.js?v=abc1234" defer></script>')
            ->toContain('<link rel="preconnect" href="https://www.gstatic.com" crossorigin>')
            ->not->toContain("isn't built yet");
        expect(strpos($html, 'flutter_bootstrap.js'))->toBeGreaterThan(strpos($html, '<main id="seo">'));
    });

    expect(file_exists(public_path('flutter_bootstrap.js')))->toBeFalse();
});

it('serves the private screens as noindex shells', function (string $url, string $title) {
    $response = $this->get($url.'?lang=en')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect((string) $response->getContent())
        ->toContain('<meta name="robots" content="noindex, nofollow">')
        ->toContain("<title>{$title} · Platter</title>")
        ->toContain('<div id="app"></div>')
        ->not->toContain('rel="canonical"')
        ->not->toContain('hreflang=')
        ->not->toContain('application/ld+json');
})->with([
    ['/orders', 'Your orders'],
    ['/orders/ORD-1001', 'Your orders'],
    ['/wallet', 'Points and rewards'],
    ['/account', 'Your account'],
    ['/checkout', 'Checkout'],
]);

it('never puts order data in the tracking page', function () {
    $response = $this->get('/t/ORD-7F3K9?k=s3cr3t-tracking-token-0123456789ab', ['Accept-Language' => ''])
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect((string) $response->getContent())
        ->toContain('<meta name="robots" content="noindex, nofollow">')
        ->toContain('<title>تتبّع طلبك · Platter</title>')
        ->not->toContain('ORD-7F3K9')
        ->not->toContain('s3cr3t');
});

it('keeps the public pages free of session cookies', function () {
    $response = $this->get('/?lang=en');

    expect($response->headers->getCookies())->toBe([]);
});

it('answers unknown pages with the branded 404 but leaves the API its JSON 404', function () {
    $html = (string) $this->get('/no/such/page?lang=en')->assertNotFound()->getContent();
    expect($html)->toContain('Page not found')->toContain('<meta name="robots" content="noindex, nofollow">');

    $this->getJson('/api/v1/no-such-endpoint')->assertNotFound()->assertJsonStructure(['message']);
});

it('ships the share card the pages point at', function () {
    $card = public_path('brand/sufra-share.jpg');

    expect(is_file($card))->toBeTrue();
    expect(getimagesize($card))->toMatchArray([0 => 1200, 1 => 630, 'mime' => 'image/jpeg']);
});

it('asks for the script right away when it is deployed', function () {
    withFakeFlutterBuild(function () {
        $version = app(AppShell::class)->version();
        $script = public_path("main.{$version}.dart.js");
        $preload = '<link rel="preload" href="/main.'.$version.'.dart.js" as="script">';

        expect((string) $this->get('/?lang=en')->assertOk()->getContent())->not->toContain('rel="preload"');

        cache()->flush();
        file_put_contents($script, "/* test stand-in */\n");
        try {
            expect((string) $this->get('/?lang=en')->assertOk()->getContent())->toContain($preload);
        } finally {
            @unlink($script);
        }
    });
});

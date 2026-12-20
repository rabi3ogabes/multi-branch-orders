<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.url' => 'https://order.example.test', 'app.name' => 'Platter']);
    // Monday 2026-12-14, 16:00 in Riyadh.
    $this->travelTo(CarbonImmutable::parse('2026-12-14 13:00', 'UTC'));

    $this->brand = Brand::factory()->create([
        'slug' => 'burger-house',
        'name_en' => 'Burger House',
        'name_ar' => 'بيت البرجر',
        'tagline_en' => 'Flame-grilled since 1998',
        'tagline_ar' => 'مشوي على اللهب منذ ١٩٩٨',
        'logo_path' => 'brands/burger-house.png',
        'colors' => ['primary' => '#C8102E'],
    ]);
    $this->branch = Branch::factory()->create([
        'brand_id' => $this->brand->id,
        'name_en' => 'Olaya',
        'name_ar' => 'العليا',
        'phone' => '+966 11 000 0000',
        'address_en' => 'Olaya Street, Riyadh',
        'address_ar' => 'شارع العليا، الرياض',
        'lat' => 24.69,
        'lng' => 46.68,
        'opening_hours' => [
            'mon' => [['12:00', '15:00'], ['18:00', '01:00']],
            'tue' => [['12:00', '01:00']],
            'fri' => [['00:00', '24:00']],
        ],
    ]);

    $burgers = Category::factory()->create(['brand_id' => $this->brand->id, 'name_en' => 'Burgers', 'name_ar' => 'برجر', 'sort' => 1]);
    $drinks = Category::factory()->create(['brand_id' => $this->brand->id, 'name_en' => 'Drinks', 'name_ar' => 'مشروبات', 'sort' => 2]);
    $this->classic = Product::factory()->create([
        'category_id' => $burgers->id, 'name_en' => 'Classic Burger', 'name_ar' => 'برجر كلاسيك',
        'description_en' => 'Beef, cheddar & pickles', 'base_price' => 2450, 'calories' => 640,
        'image_path' => 'products/classic.jpg',
    ]);
    $this->double = Product::factory()->create([
        'category_id' => $burgers->id, 'name_en' => 'Double Smash', 'name_ar' => 'دبل سماش', 'base_price' => 3200,
    ]);
    $this->cola = Product::factory()->create([
        'category_id' => $drinks->id, 'name_en' => 'Cola', 'name_ar' => 'كولا', 'base_price' => 600,
    ]);
});

/**
 * @return array<string, mixed>
 */
function jsonLdOf(TestResponse $response): array
{
    preg_match('#<script type="application/ld\+json">(.+?)</script>#s', (string) $response->getContent(), $m);
    expect($m)->toHaveKey(1);

    $data = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    expect($data)->toBeArray();

    return $data;
}

it('renders the brand head in Arabic by default', function () {
    // No Accept-Language at all (the test client sends "en-us" by default).
    $response = $this->get('/b/burger-house', ['Accept-Language' => ''])
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertHeader('Vary', 'Accept-Language');

    $html = (string) $response->getContent();
    expect($html)
        ->toContain('<html lang="ar" dir="rtl"')
        ->toContain('<title>بيت البرجر · القائمة والطلب أونلاين</title>')
        ->toContain('<meta name="theme-color" content="#C8102E">')
        ->toContain('<link rel="canonical" href="https://order.example.test/b/burger-house">')
        ->toContain('<meta property="og:image" content="https://order.example.test/storage/brands/burger-house.png">')
        ->toContain('<meta name="twitter:card" content="summary">')
        ->toContain('<meta property="og:locale" content="ar_SA">')
        ->toContain('<link rel="manifest" href="/manifest.json">')
        ->toContain('<link rel="apple-touch-icon"')
        ->toContain('<meta name="robots" content="index, follow')
        ->toContain('<main id="seo">')
        ->toContain('<div id="app"></div>')
        ->toContain("window.__appReady = () => document.getElementById('seo')?.remove()")
        ->toContain('برجر كلاسيك')
        ->toContain('24.50 ر.س');
});

it('follows ?lang and Accept-Language', function () {
    $en = (string) $this->get('/b/burger-house?lang=en')->assertOk()->assertHeaderMissing('Vary')->getContent();
    expect($en)
        ->toContain('<html lang="en" dir="ltr"')
        ->toContain('<title>Burger House · Menu and online ordering</title>')
        ->toContain('content="Burger House: Flame-grilled since 1998.')
        ->toContain('<link rel="canonical" href="https://order.example.test/b/burger-house?lang=en">')
        ->toContain('Classic Burger')
        ->toContain('24.50 SAR')
        ->toContain('href="/b/burger-house?lang=en#c-');

    $negotiated = (string) $this->get('/b/burger-house', ['Accept-Language' => 'en-GB,en;q=0.9,ar;q=0.5'])->getContent();
    expect($negotiated)->toContain('<html lang="en" dir="ltr"');

    $unknown = (string) $this->get('/b/burger-house', ['Accept-Language' => 'fr-FR,de;q=0.8'])->getContent();
    expect($unknown)->toContain('<html lang="ar" dir="rtl"');

    $bogus = (string) $this->get('/b/burger-house?lang=xx', ['Accept-Language' => 'en'])->getContent();
    expect($bogus)->toContain('<html lang="en"');
});

it('lists hreflang alternates for both languages and x-default', function () {
    $html = (string) $this->get('/b/burger-house?lang=en')->getContent();

    expect($html)
        ->toContain('<link rel="alternate" hreflang="ar" href="https://order.example.test/b/burger-house?lang=ar">')
        ->toContain('<link rel="alternate" hreflang="en" href="https://order.example.test/b/burger-house?lang=en">')
        ->toContain('<link rel="alternate" hreflang="x-default" href="https://order.example.test/b/burger-house">');
});

it('renders a different head per brand', function () {
    Brand::factory()->create(['slug' => 'green-bowl', 'name_en' => 'Green Bowl', 'colors' => ['primary' => '#2E7D32']]);

    $html = (string) $this->get('/b/green-bowl?lang=en')->assertOk()->getContent();

    expect($html)
        ->toContain('<title>Green Bowl · Menu and online ordering</title>')
        ->toContain('<meta name="theme-color" content="#2E7D32">')
        ->toContain('<meta property="og:image" content="https://order.example.test/brand/sufra-share.jpg">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">')
        ->not->toContain('Burger House')
        ->toContain('The menu is being prepared.');
});

it('shares the cover photo as a large card and lists it in the JSON-LD', function () {
    $this->brand->update(['cover_path' => 'brands/burger-house-cover.jpg']);

    $response = $this->get('/b/burger-house?lang=en')->assertOk();
    $cover = 'https://order.example.test/storage/brands/burger-house-cover.jpg';

    expect((string) $response->getContent())
        ->toContain('<meta property="og:image" content="'.$cover.'">')
        ->toContain('<meta name="twitter:image" content="'.$cover.'">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">');
    expect(jsonLdOf($response)['image'])
        ->toBe([$cover, 'https://order.example.test/storage/brands/burger-house.png']);
});

it('keeps the small card for a brand with only a logo', function () {
    $response = $this->get('/b/burger-house?lang=en')->assertOk();

    expect((string) $response->getContent())->toContain('<meta name="twitter:card" content="summary">');
    expect(jsonLdOf($response)['image'])->toBe('https://order.example.test/storage/brands/burger-house.png');
});

it('falls back to the platform colour when the brand colour is unsafe', function () {
    $this->brand->update(['colors' => ['primary' => 'red;}</style><script>']]);

    $html = (string) $this->get('/b/burger-house?lang=en')->getContent();

    expect($html)->toContain('<meta name="theme-color" content="#8A1538">')
        ->not->toContain('</style><script>');
});

it('publishes a Restaurant JSON-LD with the menu and prices', function () {
    $data = jsonLdOf($this->get('/b/burger-house?lang=en'));

    expect($data['@context'])->toBe('https://schema.org')
        ->and($data['@type'])->toBe('Restaurant')
        ->and($data['name'])->toBe('Burger House')
        ->and($data['url'])->toBe('https://order.example.test/b/burger-house?lang=en')
        ->and($data['logo'])->toBe('https://order.example.test/storage/brands/burger-house.png')
        ->and($data['telephone'])->toBe('+966 11 000 0000')
        ->and($data['address'])->toBe(['@type' => 'PostalAddress', 'streetAddress' => 'Olaya Street, Riyadh'])
        ->and($data['geo'])->toBe(['@type' => 'GeoCoordinates', 'latitude' => 24.69, 'longitude' => 46.68])
        ->and($data['priceRange'])->toBe('6.00–32.00 SAR');

    $sections = $data['hasMenu']['hasMenuSection'];
    expect($data['hasMenu']['@type'])->toBe('Menu')
        ->and(array_column($sections, 'name'))->toBe(['Burgers', 'Drinks'])
        ->and(array_column($sections[0]['hasMenuItem'], 'name'))->toBe(['Classic Burger', 'Double Smash']);

    $classic = $sections[0]['hasMenuItem'][0];
    expect($classic['@type'])->toBe('MenuItem')
        ->and($classic['description'])->toBe('Beef, cheddar & pickles')
        ->and($classic['offers'])->toBe([
            '@type' => 'Offer',
            'price' => '24.50',
            'priceCurrency' => 'SAR',
            'availability' => 'https://schema.org/InStock',
        ])
        ->and($classic['nutrition']['calories'])->toBe('640 calories')
        ->and($sections[1]['hasMenuItem'][0]['offers']['price'])->toBe('6.00');
});

it('describes opening hours, grouping days and past-midnight shifts', function () {
    $specs = jsonLdOf($this->get('/b/burger-house?lang=en'))['openingHoursSpecification'];

    $byTime = collect($specs)->keyBy(fn (array $s) => $s['opens'].'-'.$s['closes']);
    expect($byTime->keys()->sort()->values()->all())->toBe(['00:00-23:59', '12:00-01:00', '12:00-15:00', '18:00-01:00'])
        ->and($byTime['12:00-15:00']['dayOfWeek'])->toBe(['https://schema.org/Monday'])
        ->and($byTime['00:00-23:59']['dayOfWeek'])->toBe(['https://schema.org/Friday']);

    $html = (string) $this->get('/b/burger-house?lang=en')->getContent();
    expect($html)->toContain('<span dir="ltr">12:00–15:00</span>, <span dir="ltr">18:00–01:00</span>')->toContain('Open 24 hours')->toContain('Closed');
});

it('keeps branch prices, availability and switched-off products in the page', function () {
    BranchProduct::create(['branch_id' => $this->branch->id, 'product_id' => $this->classic->id, 'price_override' => 2600, 'is_available' => true, 'sold_out' => true]);
    BranchProduct::create(['branch_id' => $this->branch->id, 'product_id' => $this->double->id, 'is_available' => false]);

    $response = $this->get('/b/burger-house?lang=en');
    $items = jsonLdOf($response)['hasMenu']['hasMenuSection'][0]['hasMenuItem'];

    expect(array_column($items, 'name'))->toBe(['Classic Burger'])
        ->and($items[0]['offers']['price'])->toBe('26.00')
        ->and($items[0]['offers']['availability'])->toBe('https://schema.org/OutOfStock')
        ->and((string) $response->getContent())->toContain('Sold out')->not->toContain('Double Smash');
});

it('escapes menu text inside the JSON-LD script', function () {
    $this->cola->update(['name_en' => 'Cola</script><script>alert(1)</script>']);

    $response = $this->get('/b/burger-house?lang=en');

    expect((string) $response->getContent())->not->toContain('<script>alert(1)');
    expect(jsonLdOf($response)['hasMenu']['hasMenuSection'][1]['hasMenuItem'][0]['name'])
        ->toBe('Cola</script><script>alert(1)</script>');
});

it('lazy-loads menu images with explicit dimensions and keeps the CSS inline and small', function () {
    $html = (string) $this->get('/b/burger-house?lang=en')->getContent();

    expect($html)->toContain('/storage/products/classic.jpg" alt="Classic Burger" width="112" height="112" loading="lazy" decoding="async">')
        ->toContain('width="76" height="76" fetchpriority="high"')
        ->not->toContain('<link rel="stylesheet"')
        ->not->toContain('fonts.googleapis.com');

    preg_match('#<style>(.*?)</style>#s', $html, $css);
    expect(strlen($css[1]))->toBeLessThan(6 * 1024);
});

it('draws menu photos from small WebP copies and keeps the originals for search', function () {
    Storage::fake('public');
    $img = imagecreatetruecolor(900, 900);
    ob_start();
    imagejpeg($img);
    Storage::disk('public')->put('products/classic.jpg', (string) ob_get_clean());

    $response = $this->get('/b/burger-house?lang=en');
    $thumb = 'https://order.example.test/storage/_thumbs/240/products/classic.jpg.webp';
    $thumb2x = 'https://order.example.test/storage/_thumbs/480/products/classic.jpg.webp';

    expect((string) $response->getContent())
        ->toContain('<img class="thumb" src="'.$thumb.'" srcset="'.$thumb.' 1x, '.$thumb2x.' 2x" alt="Classic Burger"');
    expect(jsonLdOf($response)['hasMenu']['hasMenuSection'][0]['hasMenuItem'][0]['image'])
        ->toEndWith('/storage/products/classic.jpg');
});

it('names the plain URL as its own canonical and each ?lang URL as its own', function () {
    expect((string) $this->get('/b/burger-house', ['Accept-Language' => 'en'])->getContent())
        ->toContain('<link rel="canonical" href="https://order.example.test/b/burger-house">');
    expect((string) $this->get('/b/burger-house?lang=ar')->getContent())
        ->toContain('<link rel="canonical" href="https://order.example.test/b/burger-house?lang=ar">');
    expect((string) $this->get('/')->getContent())
        ->toContain('<link rel="canonical" href="https://order.example.test/">');
});

it('serves the menu fresh after a menu edit despite the page cache', function () {
    $this->get('/b/burger-house?lang=en')->assertSee('Classic Burger');

    $this->classic->update(['name_en' => 'Classic Cheeseburger']);

    $this->get('/b/burger-house?lang=en')->assertSee('Classic Cheeseburger');
});

it('answers an unknown or inactive brand with the branded 404', function () {
    Brand::factory()->create(['slug' => 'closed-down', 'is_active' => false]);

    foreach (['/b/no-such-brand', '/b/closed-down'] as $url) {
        $html = (string) $this->get($url.'?lang=en')->assertNotFound()->getContent();

        expect($html)
            ->toContain('<html lang="en" dir="ltr"')
            ->toContain('<meta name="robots" content="noindex, nofollow">')
            ->toContain('Page not found')
            ->toContain('See all restaurants')
            ->toContain('<style>');
    }
});

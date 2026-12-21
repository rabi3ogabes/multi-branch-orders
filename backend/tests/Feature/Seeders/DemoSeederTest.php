<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Support\GeoJsonPolygon;
use App\Domain\Customers\Storefronts;
use App\Domain\Menu\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoBranchManagers;
use Database\Seeders\DemoPhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('seeds a complete demo that can be seeded twice', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Brand::count())->toBe(4)
        ->and(Branch::count())->toBe(7)
        ->and(User::count())->toBe(7 + count(DemoBranchManagers::phones()))
        ->and(Product::count())->toBeGreaterThan(30);

    foreach (Branch::all() as $branch) {
        expect(GeoJsonPolygon::validate($branch->delivery_zone))->toBe([])
            ->and($branch->coversPoint($branch->lat, $branch->lng))->toBeTrue();
    }

    foreach (Product::all() as $product) {
        expect($product->name_ar)->not->toBe('')->and($product->base_price)->toBeGreaterThan(0);
    }
});

it('gives each demo user the right access', function () {
    $this->seed(DatabaseSeeder::class);

    $this->actingAs(User::where('email', 'burger.manager@demo.test')->sole());
    expect(Brand::pluck('slug')->all())->toBe(['burger-house'])
        ->and(Branch::count())->toBe(2);

    $this->actingAs(User::where('phone', '+97455000004')->sole());
    expect(Branch::pluck('slug')->all())->toBe(['burger-house-west-bay']);
});

it('serves a seeded menu over the API with the West Bay overrides', function () {
    $this->seed(DatabaseSeeder::class);
    $westBay = Branch::where('slug', 'burger-house-west-bay')->sole();

    $menu = $this->withHeader('Accept-Language', 'ar')->getJson("/api/v1/branches/{$westBay->id}/menu")->assertOk()->json('data');
    $products = collect($menu['categories'])->flatMap(fn ($c) => $c['products']);

    expect($menu['categories'][0]['name'])->toBe('برجر المميز')
        ->and($products->where('is_available', false))->toHaveCount(1)
        ->and($products->firstWhere('price', 2700)['base_price'] ?? null)->toBe(2900);
});

it('routes a West Bay address to Burger House West Bay first', function () {
    $this->seed(DatabaseSeeder::class);

    $this->getJson('/api/v1/zones/lookup?lat=25.3215&lng=51.5280&brand_id='.Brand::where('slug', 'burger-house')->value('id'))
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'burger-house-west-bay');
});

it('seeds a Qatar demo: Doha branches, +974 numbers, riyals and the store offers', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Branch::pluck('timezone')->unique()->all())->toBe(['Asia/Qatar'])
        ->and(User::pluck('phone')->every(fn (string $p) => str_starts_with($p, '+974')))->toBeTrue()
        ->and(Branch::pluck('phone')->every(fn (string $p) => str_starts_with($p, '+974')))->toBeTrue();

    $this->getJson('/api/v1/offers')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.headline', '20% off your first order')
        ->assertJsonPath('data.0.code', 'WELCOME20')
        ->assertJsonPath('data.1.brand.slug', 'pizza-roma');
});

it('dresses the demo with brand covers and a photo of every dish, keeping uploaded ones', function () {
    Storage::fake('public');
    $this->seed(DatabaseSeeder::class);

    $burger = Brand::where('slug', 'burger-house')->sole();
    expect($burger->cover_path)->toBe('demo/cover-burger-house.jpg');
    Storage::disk('public')->assertExists('demo/cover-burger-house.jpg');
    expect(Product::whereNull('image_path')->count())->toBe(0)
        ->and(Product::where('name_en', 'Classic Smash')->sole()->image_path)->toBe('demo/classic-smash.jpg');

    $card = Storefronts::brand($burger);
    // The apps get the seeded cover as its 1280 px WebP copy.
    expect($card['cover_url'])->toEndWith('/storage/_thumbs/1280/demo/cover-burger-house.jpg.webp');

    $burger->update(['cover_path' => 'brands/covers/mine.jpg']);
    $this->seed(DemoPhotos::class);
    expect($burger->fresh()?->cover_path)->toBe('brands/covers/mine.jpg');
});

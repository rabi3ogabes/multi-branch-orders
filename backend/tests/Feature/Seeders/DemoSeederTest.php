<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Support\GeoJsonPolygon;
use App\Domain\Menu\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds a complete demo that can be seeded twice', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Brand::count())->toBe(3)
        ->and(Branch::count())->toBe(6)
        ->and(User::count())->toBe(7)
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

    $this->actingAs(User::where('phone', '+966500000004')->sole());
    expect(Branch::pluck('slug')->all())->toBe(['burger-house-olaya']);
});

it('serves a seeded menu over the API with the Olaya overrides', function () {
    $this->seed(DatabaseSeeder::class);
    $olaya = Branch::where('slug', 'burger-house-olaya')->sole();

    $menu = $this->withHeader('Accept-Language', 'ar')->getJson("/api/v1/branches/{$olaya->id}/menu")->assertOk()->json('data');
    $products = collect($menu['categories'])->flatMap(fn ($c) => $c['products']);

    expect($menu['categories'][0]['name'])->toBe('برجر المميز')
        ->and($products->where('is_available', false))->toHaveCount(1)
        ->and($products->firstWhere('price', 2700)['base_price'] ?? null)->toBe(2900);
});

it('routes an Olaya address to Burger House Olaya first', function () {
    $this->seed(DatabaseSeeder::class);

    $this->getJson('/api/v1/zones/lookup?lat=24.6952&lng=46.6852&brand_id='.Brand::where('slug', 'burger-house')->value('id'))
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'burger-house-olaya');
});

<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Menu\Models\BranchOption;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->other = Branch::factory()->create(['brand_id' => $this->branch->brand_id]);

    $this->burgers = Category::factory()->create(['brand_id' => $this->branch->brand_id, 'name_en' => 'Burgers', 'name_ar' => 'برجر', 'sort' => 1]);
    $this->classic = Product::factory()->create(['category_id' => $this->burgers->id, 'name_en' => 'Classic', 'name_ar' => 'كلاسيك', 'base_price' => 2900, 'sort' => 1]);
    $this->double = Product::factory()->create(['category_id' => $this->burgers->id, 'name_en' => 'Double', 'name_ar' => 'دبل', 'base_price' => 3900, 'sort' => 2]);

    $this->size = OptionGroup::create(['product_id' => $this->classic->id, 'name_en' => 'Size', 'name_ar' => 'الحجم', 'min_select' => 1, 'max_select' => 1]);
    $this->regular = Option::create(['option_group_id' => $this->size->id, 'name_en' => 'Regular', 'name_ar' => 'عادي', 'price_delta' => 0, 'is_default' => true, 'sort' => 1]);
    $this->large = Option::create(['option_group_id' => $this->size->id, 'name_en' => 'Large', 'name_ar' => 'كبير', 'price_delta' => 500, 'sort' => 2]);
});

function menuFor(Branch $branch, string $locale = 'en'): array
{
    return test()->withHeader('Accept-Language', $locale)
        ->getJson("/api/v1/branches/{$branch->id}/menu")
        ->assertOk()
        ->json('data');
}

function productIn(array $menu, int $id): ?array
{
    foreach ($menu['categories'] as $category) {
        foreach ($category['products'] as $product) {
            if ($product['id'] === $id) {
                return $product;
            }
        }
    }

    return null;
}

it('serves the brand menu in the requested language with options and minor-unit prices', function () {
    $menu = menuFor($this->branch, 'ar');

    expect($menu['currency'])->toBe('SAR')
        ->and($menu['categories'][0]['name'])->toBe('برجر')
        ->and(array_column($menu['categories'][0]['products'], 'name'))->toBe(['كلاسيك', 'دبل']);

    $classic = productIn($menu, $this->classic->id);
    expect($classic['price'])->toBe(2900)
        ->and($classic['option_groups'][0]['required'])->toBeTrue()
        ->and(array_column($classic['option_groups'][0]['options'], 'price_delta'))->toBe([0, 500]);
});

it('merges branch overrides: price, hidden items and sold-out options', function () {
    BranchProduct::create(['branch_id' => $this->branch->id, 'product_id' => $this->classic->id, 'price_override' => 2500]);
    BranchProduct::create(['branch_id' => $this->branch->id, 'product_id' => $this->double->id, 'is_available' => false]);
    BranchOption::create(['branch_id' => $this->branch->id, 'option_id' => $this->large->id, 'out_of_stock_until' => now()->addHour()]);

    $menu = menuFor($this->branch);
    $classic = productIn($menu, $this->classic->id);

    expect($classic['price'])->toBe(2500)
        ->and($classic['base_price'])->toBe(2900)
        ->and(productIn($menu, $this->double->id))->toBeNull()
        ->and($classic['option_groups'][0]['options'][1]['is_available'])->toBeFalse();

    // The other branch of the same brand is untouched.
    $otherMenu = menuFor($this->other);
    expect(productIn($otherMenu, $this->classic->id)['price'])->toBe(2900)
        ->and(productIn($otherMenu, $this->double->id))->not->toBeNull();
});

it('brings sold-out items back automatically when their time is up', function () {
    BranchProduct::create(['branch_id' => $this->branch->id, 'product_id' => $this->classic->id, 'out_of_stock_until' => now()->addMinutes(30)]);

    $soldOut = productIn(menuFor($this->branch), $this->classic->id);
    expect($soldOut['is_available'])->toBeFalse()
        ->and($soldOut['available_again_at'])->not->toBeNull();

    $this->travel(31)->minutes();

    $back = productIn(menuFor($this->branch), $this->classic->id);
    expect($back['is_available'])->toBeTrue()
        ->and($back['available_again_at'])->toBeNull();
});

it('serves from cache and rebuilds when the menu changes', function () {
    $first = menuFor($this->branch);

    // A write that bypasses Eloquent is not seen: proof the cache is used.
    DB::table('products')->where('id', $this->classic->id)->update(['base_price' => 1]);
    expect(productIn(menuFor($this->branch), $this->classic->id)['price'])->toBe(2900);

    // An Eloquent change bumps the brand version and the next read is fresh.
    $this->double->update(['base_price' => 4500]);
    $fresh = menuFor($this->branch);

    expect($fresh['version'])->toBeGreaterThan($first['version'])
        ->and(productIn($fresh, $this->double->id)['price'])->toBe(4500);
});

it('invalidates on option and override changes too', function () {
    $v1 = menuFor($this->branch)['version'];
    $this->large->update(['price_delta' => 700]);
    $v2 = menuFor($this->branch)['version'];
    BranchProduct::create(['branch_id' => $this->branch->id, 'product_id' => $this->classic->id, 'price_override' => 2000]);
    $v3 = menuFor($this->branch)['version'];

    expect($v2)->toBeGreaterThan($v1)->and($v3)->toBeGreaterThan($v2);
});

it('answers 304 when the app already has this menu', function () {
    $etag = $this->getJson("/api/v1/branches/{$this->branch->id}/menu")->headers->get('ETag');

    $this->withHeader('If-None-Match', $etag)
        ->getJson("/api/v1/branches/{$this->branch->id}/menu")
        ->assertStatus(304);
});

it('leaves out inactive categories and products, and 404s inactive branches', function () {
    $this->double->update(['is_active' => false]);
    $drinks = Category::factory()->create(['brand_id' => $this->branch->brand_id, 'is_active' => false]);
    Product::factory()->create(['category_id' => $drinks->id]);

    $menu = menuFor($this->branch);
    expect($menu['categories'])->toHaveCount(1)
        ->and(productIn($menu, $this->double->id))->toBeNull();

    $this->branch->update(['is_active' => false]);
    $this->getJson("/api/v1/branches/{$this->branch->id}/menu")->assertNotFound();
});

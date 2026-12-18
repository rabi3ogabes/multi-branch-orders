<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Domain\Menu\Support\MenuCache;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00:00', 'UTC'));
    $this->kit = OrderKit::build();
    $this->brand = Brand::factory()->for($this->kit->company)->create(['slug' => 'slow-grill']);
    $this->branch = Branch::factory()->for($this->brand)->at(24.6700, 46.7000, 6)->create()->refresh();
    $this->category = Category::factory()->for($this->brand)->create();
    $this->dish = Product::factory()->create(['category_id' => $this->category->id, 'prep_minutes' => 20]);
});

function foodCourtEta(string $slug): int
{
    $entry = collect(test()->getJson('/api/v1/foodcourt?lat='.OrderKit::HOME['lat'].'&lng='.OrderKit::HOME['lng'])
        ->assertOk()->json('data'))->firstWhere('brand.slug', $slug);

    return (int) $entry['eta_min'];
}

it('caches the brand typical prep time under the menu version', function () {
    $keys = app(MenuCache::class);
    $first = foodCourtEta('slow-grill');

    expect(cache()->get($keys->typicalPrepKey($this->brand->id)))->toBe(20);

    // Served from the cache: no average over products on the next request.
    DB::enableQueryLog();
    expect(foodCourtEta('slow-grill'))->toBe($first);
    $averages = collect(DB::getQueryLog())->filter(fn (array $q) => str_contains(strtolower($q['query']), 'avg('));
    DB::disableQueryLog();

    expect($averages)->toBeEmpty();
});

it('rebuilds the typical prep time when a dish changes', function () {
    $before = foodCourtEta('slow-grill');
    $version = app(MenuCache::class)->version($this->brand->id);

    $this->dish->update(['prep_minutes' => 50]);

    expect(app(MenuCache::class)->version($this->brand->id))->toBe($version + 1)
        ->and(cache()->get(app(MenuCache::class)->typicalPrepKey($this->brand->id)))->toBeNull()
        ->and(foodCourtEta('slow-grill'))->toBe($before + 30);
});

it('rebuilds the typical prep time when a dish is added or switched off', function () {
    foodCourtEta('slow-grill');

    Product::factory()->create(['category_id' => $this->category->id, 'prep_minutes' => 40]);
    expect(cache()->get(app(MenuCache::class)->typicalPrepKey($this->brand->id)))->toBeNull();
    foodCourtEta('slow-grill');
    expect(cache()->get(app(MenuCache::class)->typicalPrepKey($this->brand->id)))->toBe(30);

    $this->dish->update(['is_active' => false]);
    foodCourtEta('slow-grill');
    expect(cache()->get(app(MenuCache::class)->typicalPrepKey($this->brand->id)))->toBe(40);
});

it('keeps food court queries flat as branches are added', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        foodCourtEta('slow-grill');
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    $count(); // warm the menu, settings and prep caches
    $before = $count();

    foreach (range(1, 4) as $i) {
        $brand = Brand::factory()->for($this->kit->company)->create(['slug' => 'extra-'.$i]);
        Branch::factory()->for($brand)->at(24.6750 + $i * 0.001, 46.7020, 6)->create();
        Product::factory()->create(['category_id' => Category::factory()->for($brand)->create()->id, 'prep_minutes' => 15]);
    }
    $count();
    $after = $count();

    // Branch rows, hour exceptions and kitchen loads are read in batches;
    // menus, typical prep and settings come from the cache.
    expect($after)->toBe($before);
});

it('serves settings from the cache until a value changes', function () {
    $settings = app(SettingsService::class);
    $scope = $this->branch->settingScope();
    $settings->get('order.busy_at_percent', $scope);

    DB::enableQueryLog();
    expect($settings->get('order.busy_at_percent', $scope))->toBe(100);
    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();

    $settings->set('order.busy_at_percent', 80, SettingLevel::Branch, $this->branch->id);

    expect($settings->get('order.busy_at_percent', $scope))->toBe(80);
});

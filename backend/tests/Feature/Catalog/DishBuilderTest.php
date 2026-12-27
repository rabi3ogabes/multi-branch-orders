<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Menu\Builder\BuilderScene;
use App\Domain\Menu\Builder\LayerArt;
use App\Domain\Menu\Builder\OrderStyle;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use Database\Seeders\DemoBuilder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\World;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
});

function builderMenu(Branch $branch): array
{
    return test()->getJson("/api/v1/branches/{$branch->id}/menu")->assertOk()->json('data');
}

function builderProduct(array $menu, int $id): array
{
    return collect($menu['categories'])->flatMap(fn (array $category) => $category['products'])->firstWhere('id', $id);
}

function svgLayer(string $path, int $width, int $height): string
{
    Storage::disk('public')->put($path, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$width.' '.$height.'"><rect width="10" height="10"/></svg>');

    return $path;
}

it('keeps every product on the standard list until the admin switches it', function () {
    $branch = Branch::factory()->create();
    $category = Category::factory()->create(['brand_id' => $branch->brand_id]);
    $product = Product::factory()->create(['category_id' => $category->id]);
    $group = OptionGroup::create(['product_id' => $product->id, 'name_en' => 'Size', 'name_ar' => 'الحجم', 'min_select' => 1, 'max_select' => 1]);
    Option::create(['option_group_id' => $group->id, 'name_en' => 'Regular', 'name_ar' => 'عادي', 'price_delta' => 0]);

    $served = builderProduct(builderMenu($branch), $product->id);

    expect($product->fresh()->order_style)->toBe(OrderStyle::Standard)
        ->and($served['order_style'])->toBe('standard')
        ->and($served['builder'])->toBeNull()
        ->and($served['option_groups'][0]['options'][0]['layer'])->toBeNull();
});

it('serves a builder product with its scene and each choice picture in step order', function () {
    $branch = Branch::factory()->create();
    $category = Category::factory()->create(['brand_id' => $branch->brand_id]);
    $burger = Product::factory()->create([
        'category_id' => $category->id,
        'order_style' => OrderStyle::Builder,
        'builder_scene' => BuilderScene::Stack,
    ]);
    $bun = OptionGroup::create(['product_id' => $burger->id, 'name_en' => 'Bun', 'name_ar' => 'الخبز', 'min_select' => 1, 'max_select' => 1, 'sort' => 0]);
    Option::create([
        'option_group_id' => $bun->id, 'name_en' => 'Sesame', 'name_ar' => 'سمسم', 'price_delta' => 0,
        'layer_path' => svgLayer('builder/bun-bottom.svg', 512, 92),
        'layer_top_path' => svgLayer('builder/bun-top.svg', 512, 170),
    ]);
    $extras = OptionGroup::create(['product_id' => $burger->id, 'name_en' => 'Extras', 'name_ar' => 'إضافات', 'min_select' => 0, 'max_select' => 3, 'sort' => 1]);
    Option::create(['option_group_id' => $extras->id, 'name_en' => 'Pickles', 'name_ar' => 'مخلل', 'price_delta' => 0]);

    $served = builderProduct(builderMenu($branch), $burger->id);
    $sesame = $served['option_groups'][0]['options'][0];

    expect($served['order_style'])->toBe('builder')
        ->and($served['builder'])->toBe(['scene' => 'stack'])
        ->and($sesame['layer']['url'])->toEndWith('/storage/builder/bun-bottom.svg')
        ->and($sesame['layer']['aspect'])->toBe(0.1797)
        ->and($sesame['layer_top']['aspect'])->toBe(0.332)
        // A choice without a picture is still offered; it just adds nothing to the picture.
        ->and($served['option_groups'][1]['options'][0]['layer'])->toBeNull();
});

it('falls back to the board scene for a builder product without one', function () {
    $branch = Branch::factory()->create();
    $category = Category::factory()->create(['brand_id' => $branch->brand_id]);
    $pizza = Product::factory()->create(['category_id' => $category->id, 'order_style' => OrderStyle::Builder]);

    expect(builderProduct(builderMenu($branch), $pizza->id)['builder'])->toBe(['scene' => 'board']);
});

it('measures the height of a picture against its width', function () {
    $disk = Storage::disk('public');
    $disk->put('a.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"/>');
    $disk->put('b.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="400px" height="100px"/>');
    $image = imagecreatetruecolor(300, 150);
    ob_start();
    imagepng($image);
    $disk->put('c.png', (string) ob_get_clean());
    $disk->put('broken.svg', '<svg/>');

    expect(LayerArt::aspect('a.svg'))->toBe(1.0)
        ->and(LayerArt::aspect('b.svg'))->toBe(0.25)
        ->and(LayerArt::aspect('c.png'))->toBe(0.5)
        ->and(LayerArt::aspect('broken.svg'))->toBeNull()
        ->and(LayerArt::aspect('missing.svg'))->toBeNull()
        ->and(LayerArt::aspect(null))->toBeNull();
});

it('measures a new picture when the admin replaces it', function () {
    $branch = Branch::factory()->create();
    $category = Category::factory()->create(['brand_id' => $branch->brand_id]);
    $product = Product::factory()->create(['category_id' => $category->id]);
    $group = OptionGroup::create(['product_id' => $product->id, 'name_en' => 'Cheese', 'name_ar' => 'الجبن', 'min_select' => 0, 'max_select' => 1]);
    $option = Option::create(['option_group_id' => $group->id, 'name_en' => 'Cheddar', 'name_ar' => 'شيدر', 'price_delta' => 300, 'layer_path' => svgLayer('builder/one.svg', 512, 64)]);

    expect($option->layer_aspect)->toBe(0.125);

    $option->update(['layer_path' => svgLayer('builder/two.svg', 512, 128)]);
    expect($option->fresh()->layer_aspect)->toBe(0.25);

    $option->update(['layer_path' => null]);
    expect($option->fresh()->layer_aspect)->toBeNull();
});

it('lets the admin switch a product to the visual builder and back', function () {
    $world = World::build();
    Filament::setCurrentPanel('admin');
    $this->actingAs($world->brandManager);
    $category = $world->products['a']->category;

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'category_id' => $category->id,
            'name_en' => 'Build Your Bowl',
            'name_ar' => 'اصنع وعاءك',
            'base_price' => '30.00',
            'prep_minutes' => 10,
            'order_style' => 'builder',
            'builder_scene' => 'bowl',
            'optionGroups' => [[
                'name_en' => 'Base', 'name_ar' => 'القاعدة', 'min_select' => 1, 'max_select' => 1,
                'options' => [
                    ['name_en' => 'Rice', 'name_ar' => 'أرز', 'price_delta' => '0', 'is_default' => true, 'is_active' => true],
                ],
            ]],
        ])
        ->assertSee(__('admin_catalog.products.choices.layer'))
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::where('name_en', 'Build Your Bowl')->sole();
    expect($product->order_style)->toBe(OrderStyle::Builder)
        ->and($product->builder_scene)->toBe(BuilderScene::Bowl);

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->fillForm(['order_style' => 'standard'])
        ->assertDontSee(__('admin_catalog.products.choices.layer'))
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->fresh()->order_style)->toBe(OrderStyle::Standard);
});

it('asks for the scene of a builder product', function () {
    $world = World::build();
    Filament::setCurrentPanel('admin');
    $this->actingAs($world->brandManager);

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'category_id' => $world->products['a']->category->id,
            'name_en' => 'Build Your Wrap', 'name_ar' => 'اصنع الراب',
            'base_price' => '20.00', 'prep_minutes' => 8,
            'order_style' => 'builder', 'builder_scene' => null,
        ])
        ->call('create')
        ->assertHasFormErrors(['builder_scene' => 'required']);
});

it('seeds Craft Kitchen with five builder dishes whose every choice has a picture', function () {
    $this->seed(DemoBuilder::class);
    $this->seed(DemoBuilder::class);

    $dishes = Product::query()->where('order_style', OrderStyle::Builder)->with('optionGroups.options')->orderBy('id')->get();

    expect($dishes->pluck('name_en')->all())->toBe(['Build Your Pizza', 'Build Your Burger', 'Build Your Pasta', 'Build Your Tacos', 'Build Your Salad'])
        ->and($dishes->pluck('builder_scene')->map->value->all())->toBe(['board', 'stack', 'bowl', 'plate', 'bowl'])
        ->and(Product::query()->where('order_style', OrderStyle::Standard)->count())->toBe(3);

    foreach ($dishes as $dish) {
        expect($dish->image_path)->not->toBeNull();
        Storage::disk('public')->assertExists($dish->image_path);
        foreach ($dish->optionGroups->flatMap->options as $option) {
            expect($option->layer_aspect)->toBeGreaterThan(0.0);
            Storage::disk('public')->assertExists($option->layer_path);
            // Craft Kitchen shows photos only, never the earlier drawings.
            expect($option->layer_path)->toEndWith('.webp');
        }
    }

    $buns = $dishes->firstWhere('name_en', 'Build Your Burger')->optionGroups->first()->options;
    expect($buns->every(fn (Option $bun) => $bun->layer_top_aspect !== null))->toBeTrue();
});

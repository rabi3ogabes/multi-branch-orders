<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\ArrivalCheck;
use App\Domain\Menu\Models\Product;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use App\Filament\Pages\AutomationSettings;
use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\Brands\Pages\ListBrands;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\World;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = World::build();
    Filament::setCurrentPanel('admin');
});

it('renders every admin screen for HQ', function () {
    $this->actingAs($this->world->hq);

    foreach (['/admin', '/admin/brands', '/admin/branches', '/admin/categories', '/admin/products', '/admin/users', '/admin/automation-settings',
        '/admin/branches/'.$this->world->branches['a1']->id.'/edit', '/admin/products/'.$this->world->products['a']->id.'/edit',
        '/admin/branches/create', '/admin/products/create', '/admin/users/create'] as $url) {
        $this->get($url)->assertOk();
    }
});

it('keeps customers and kitchen staff out of the panel', function (string $who) {
    $this->actingAs($this->world->{$who})->get('/admin')->assertForbidden();
})->with(['customer', 'driver', 'staff']);

it('lists only the brand manager\'s own records', function () {
    $this->actingAs($this->world->brandManager);
    $w = $this->world;

    Livewire::test(ListBranches::class)
        ->assertCanSeeTableRecords([$w->branches['a1'], $w->branches['a2']])
        ->assertCanNotSeeTableRecords([$w->branches['b1'], $w->branches['x1']]);

    Livewire::test(ListProducts::class)
        ->assertCanSeeTableRecords([$w->products['a']])
        ->assertCanNotSeeTableRecords([$w->products['b'], $w->products['x']]);

    Livewire::test(ListBrands::class)->assertCountTableRecords(1);
    Livewire::test(ListCategories::class)->assertCountTableRecords(1);

    $this->get('/admin/branches/'.$w->branches['b1']->id.'/edit')->assertNotFound();
    $this->get('/admin/users')->assertForbidden();
});

it('creates a branch with weekly hours and a drawn zone', function () {
    $this->actingAs($this->world->hq);

    Livewire::test(CreateBranch::class)
        ->fillForm([
            'brand_id' => $this->world->brands['a']->id,
            'name_en' => 'Malqa',
            'name_ar' => 'الملقا',
            'slug' => 'malqa',
            'lat' => 24.8075,
            'lng' => 46.6142,
            'status' => 'open',
            'timezone' => 'Asia/Riyadh',
            'busy_extra_minutes' => 15,
            'max_parallel_orders' => 10,
            'opening_hours.sat' => '12:00-15:00, 18:00-01:00',
            'opening_hours.fri' => '13:00-02:00',
        ])
        ->callFormComponentAction('delivery_zone', 'drawCircle', ['radius_km' => 4])
        ->call('create')
        ->assertHasNoFormErrors();

    $branch = Branch::where('slug', 'malqa')->sole();
    expect($branch->opening_hours['sat'])->toBe([['12:00', '15:00'], ['18:00', '01:00']])
        ->and($branch->opening_hours['mon'])->toBe([])
        ->and($branch->delivery_zone['type'])->toBe('Polygon')
        ->and($branch->coversPoint(24.8075, 46.6142))->toBeTrue()
        ->and($branch->company_id)->toBe($this->world->company->id);
});

it('rejects bad hours and an invalid zone', function () {
    $this->actingAs($this->world->hq);

    Livewire::test(EditBranch::class, ['record' => $this->world->branches['a1']->getRouteKey()])
        ->fillForm(['opening_hours.mon' => '9am to 5pm', 'delivery_zone' => '{"type":"Point"}'])
        ->call('save')
        ->assertHasFormErrors(['opening_hours.mon', 'delivery_zone']);
});

it('builds a product with a required size choice and stores prices in halalas', function () {
    $this->actingAs($this->world->brandManager);
    $category = $this->world->products['a']->category;

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'category_id' => $category->id,
            'name_en' => 'Truffle Burger',
            'name_ar' => 'برجر الكمأة',
            'base_price' => '42.50',
            'prep_minutes' => 12,
            'optionGroups' => [[
                'name_en' => 'Size', 'name_ar' => 'الحجم', 'min_select' => 1, 'max_select' => 1,
                'options' => [
                    ['name_en' => 'Regular', 'name_ar' => 'عادي', 'price_delta' => '0', 'is_default' => true, 'is_active' => true],
                    ['name_en' => 'Large', 'name_ar' => 'كبير', 'price_delta' => '6.00', 'is_default' => false, 'is_active' => true],
                ],
            ]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::where('name_en', 'Truffle Burger')->sole();
    expect($product->base_price)->toBe(4250)
        ->and($product->brand_id)->toBe($this->world->brands['a']->id)
        ->and($product->optionGroups()->sole()->options()->pluck('price_delta')->all())->toBe([0, 600]);
});

it('lets HQ invite branch staff with their branch', function () {
    $this->actingAs($this->world->hq);
    $branch = $this->world->branches['b1'];

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Omar',
            'phone' => '0551112222',
            'locale' => 'ar',
            'is_active' => true,
            'role' => 'branch_manager',
            'branches' => [$branch->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $omar = User::where('phone', '+966551112222')->sole();
    expect($omar->hasRole('branch_manager'))->toBeTrue()
        ->and($omar->type->value)->toBe('staff')
        ->and($omar->company_id)->toBe($this->world->company->id)
        ->and($omar->branches()->sole()->pivot->role)->toBe('branch_manager');

    Livewire::test(ListUsers::class)->assertCanSeeTableRecords([$omar]);
});

it('saves only real overrides in automation settings', function () {
    $this->actingAs($this->world->brandManager);
    $brand = $this->world->brands['a'];
    $service = app(SettingsService::class);

    $page = Livewire::test(AutomationSettings::class)
        ->assertSet('scope', 'brand:'.$brand->id)
        ->set('data.dispatch__offer_timeout_seconds', 45)
        ->call('save')
        ->assertHasNoErrors();

    $scope = new SettingScope($brand->company_id, $brand->id);
    expect($service->get('dispatch.offer_timeout_seconds', $scope))->toBe(45)
        ->and($service->sourceOf('dispatch.offer_timeout_seconds', $scope))->toBe(SettingLevel::Brand)
        // Untouched keys stay inherited.
        ->and($service->sourceOf('order.acceptance_timeout_seconds', $scope))->toBeNull();

    // Branch below inherits it.
    $branch = $this->world->branches['a1'];
    expect($service->get('dispatch.offer_timeout_seconds', new SettingScope($branch->company_id, $branch->brand_id, $branch->id)))->toBe(45);

    $page->call('resetToInherited');
    expect($service->sourceOf('dispatch.offer_timeout_seconds', $scope))->toBeNull();
});

it('picks the arrival distance from a list, "any distance" included', function () {
    app()->setLocale('en');
    $this->actingAs($this->world->hq);
    $brand = $this->world->brands['a'];
    $branch = $this->world->branches['a1'];

    $page = Livewire::test(AutomationSettings::class)
        ->set('scope', 'branch:'.$branch->id)
        ->assertSee('Any distance (no check)')->assertSee('10 m')->assertSee('500 m')->assertSee('1 km')->assertSee('10 km')
        ->assertSet('data.delivery__arrival_radius_m', 300)
        ->set('data.delivery__arrival_radius_m', 0)
        ->call('save')
        ->assertHasNoErrors();

    $here = new SettingScope($branch->company_id, $branch->brand_id, $branch->id);
    expect(ArrivalCheck::radiusFor($here))->toBeNull()
        // The rest of the brand still checks.
        ->and(ArrivalCheck::radiusFor(new SettingScope($brand->company_id, $brand->id)))->toBe(300);

    $page->set('data.delivery__arrival_radius_m', 1000)->call('save')->assertHasNoErrors();
    expect(ArrivalCheck::radiusFor($here))->toBe(1000);

    // Only the listed distances.
    $page->set('data.delivery__arrival_radius_m', 1234)->call('save')->assertHasErrors(['data.delivery__arrival_radius_m']);
});

it('does not let a brand manager pick another brand in settings', function () {
    $this->actingAs($this->world->brandManager);

    Livewire::test(AutomationSettings::class)
        ->set('scope', 'brand:'.$this->world->brands['b']->id)
        ->assertForbidden();
});

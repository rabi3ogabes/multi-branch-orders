<?php

use App\Domain\Access\AccessRequests;
use App\Domain\Access\Enums\RequestStatus;
use App\Domain\Access\Enums\RequestType;
use App\Domain\Access\Models\AccessRequest;
use App\Domain\Identity\Enums\Role;
use App\Domain\Menu\BranchMenus;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Pricing\CartPricer;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    Filament::setCurrentPanel('admin');
    $company = $this->kit->company->id;
    $this->hq = User::factory()->staff(Role::HqAdmin, $company)->create()->refresh();
    $this->brandManager = User::factory()->staff(Role::BrandManager, $company)->create()->refresh();
    $this->brandManager->managedBrands()->attach($this->kit->brand);
    $this->branchManager = User::factory()->staff(Role::BranchManager, $company)->create()->refresh();
    $this->branchManager->branches()->attach($this->kit->north, ['role' => Role::BranchManager->value]);
});

/** @return list<string> dish names on a branch's menu */
function menuDishes(int $branchId): array
{
    return collect(test()->withHeader('Accept-Language', 'en')->getJson("/api/v1/branches/{$branchId}/menu")->assertOk()->json('data.categories'))
        ->flatMap(fn (array $c) => array_column($c['products'], 'name'))->values()->all();
}

function pricedAt($branch, int $productId, ?OrderType $type = null): bool
{
    $pricer = app(CartPricer::class);
    $lines = $pricer->resolve($branch->brand_id, [['product_id' => $productId, 'quantity' => 1, 'option_ids' => []]]);

    return $pricer->priceAt($branch, $lines, CarbonImmutable::now(), $type)->isAvailable();
}

it('gives a branch its own copy of the menu, with its prices and switched-off dishes', function () {
    BranchProduct::query()->create(['branch_id' => $this->kit->north->id, 'product_id' => $this->kit->burger->id, 'price_override' => 3500, 'is_available' => true]);
    BranchProduct::query()->create(['branch_id' => $this->kit->north->id, 'product_id' => $this->kit->fries->id, 'is_available' => false]);
    $this->actingAs($this->brandManager);

    Livewire::test(EditBranch::class, ['record' => $this->kit->north->getRouteKey()])
        ->callAction('ownMenu')
        ->assertHasNoActionErrors();

    $north = $this->kit->north->refresh();
    expect($north->menu_mode)->toBe(BranchMenus::OWN);
    $own = Product::withoutGlobalScopes()->with('optionGroups')->where('branch_id', $north->id)->get()->keyBy('name_en');
    expect($own)->toHaveCount(2)
        ->and($own['Classic Burger']->base_price)->toBe(3500)
        ->and($own['Classic Burger']->optionGroups)->toHaveCount(2)
        ->and($own['Fries']->is_active)->toBeFalse()
        ->and(menuDishes($north->id))->toBe(['Classic Burger']);

    // The brand menu and the other branch don't change.
    expect(Product::withoutGlobalScopes()->whereNull('branch_id')->count())->toBe(2)
        ->and(menuDishes($this->kit->south->id))->toBe(['Classic Burger', 'Fries']);
});

it('keeps an own menu apart from changes to the shared one, and back again', function () {
    app(BranchMenus::class)->separate($this->kit->north);
    $this->kit->burger->update(['name_en' => 'Signature Burger']);

    expect(menuDishes($this->kit->north->id))->toContain('Classic Burger')->not->toContain('Signature Burger')
        ->and(menuDishes($this->kit->south->id))->toContain('Signature Burger');

    app(BranchMenus::class)->share($this->brandManager, $this->kit->north->refresh());
    expect(menuDishes($this->kit->north->id))->toContain('Signature Burger');

    // Switching to its own menu again picks up the copy it already has.
    app(BranchMenus::class)->separate($this->kit->north->refresh());
    expect(Category::withoutGlobalScopes()->where('branch_id', $this->kit->north->id)->count())->toBe(1);
});

it('sells at a branch only the dishes on its own menu', function () {
    app(BranchMenus::class)->separate($this->kit->north);
    $ownFries = Product::withoutGlobalScopes()->where('branch_id', $this->kit->north->id)->where('name_en', 'Fries')->sole();

    expect(pricedAt($this->kit->north->refresh(), $this->kit->fries->id))->toBeFalse()
        ->and(pricedAt($this->kit->north, $ownFries->id))->toBeTrue()
        ->and(pricedAt($this->kit->south, $ownFries->id))->toBeFalse()
        ->and(pricedAt($this->kit->south, $this->kit->fries->id))->toBeTrue();
});

it('offers a dish only for the order types it is set for', function () {
    $this->kit->fries->update(['channels' => ['delivery', 'pickup']]);

    expect(pricedAt($this->kit->south, $this->kit->fries->id, OrderType::Delivery))->toBeTrue()
        ->and(pricedAt($this->kit->south, $this->kit->fries->id, OrderType::DriveThru))->toBeFalse();

    $fries = collect($this->getJson("/api/v1/branches/{$this->kit->south->id}/menu")->json('data.categories.0.products'))->firstWhere('id', $this->kit->fries->id);
    expect($fries['channels'])->toBe(['delivery', 'pickup']);

    $this->kit->fries->update(['channels' => []]);
    expect($this->kit->fries->refresh()->channels)->toBeNull();
});

it('says which order types a dish is for when the cart asks for another', function () {
    $this->kit->fries->update(['channels' => ['pickup'], 'name_ar' => 'بطاطا']);
    $quote = fn (string $locale) => $this->postJson('/api/v1/orders/quote', $this->kit->delivery(), ['Accept-Language' => $locale])
        ->assertUnprocessable()->assertJsonPath('reason', 'items');

    $quote('en')->assertJsonPath('message', 'Fries is for pickup only.')->assertJsonPath('items', ['Fries']);
    $quote('ar')->assertJsonPath('message', '«بطاطا» للاستلام من الفرع فقط.');

    $this->kit->fries->update(['channels' => ['drive_thru', 'pickup']]);
    $quote('en')->assertJsonPath('message', 'Fries is for pickup and drive-thru only.');
    $quote('ar')->assertJsonPath('message', '«بطاطا» للاستلام من الفرع وللطلب من السيارة فقط.');

    // A dish that is only sold out keeps the usual words.
    $this->kit->fries->update(['channels' => null]);
    foreach ([$this->kit->north, $this->kit->south] as $branch) {
        BranchProduct::query()->create(['branch_id' => $branch->id, 'product_id' => $this->kit->fries->id, 'sold_out' => true]);
    }
    $quote('en')->assertJsonPath('message', 'Not available right now: Fries.');
});

it('lets a branch manager run their own menu freely but only suggest shared changes', function () {
    app(BranchMenus::class)->separate($this->kit->north);
    $own = Product::withoutGlobalScopes()->where('branch_id', $this->kit->north->id)->first();
    $this->actingAs($this->branchManager);

    expect(Gate::allows('update', $own))->toBeTrue()
        ->and(Gate::allows('update', $this->kit->burger))->toBeFalse();

    Livewire::test(CreateCategory::class)
        ->fillForm(['menu' => 'branch:'.$this->kit->north->id, 'name_en' => 'Drive-thru combos', 'name_ar' => 'وجبات السيارة'])
        ->call('create')
        ->assertHasNoFormErrors();
    expect(Category::withoutGlobalScopes()->where('name_en', 'Drive-thru combos')->sole())
        ->branch_id->toBe($this->kit->north->id)
        ->brand_id->toBe($this->kit->brand->id);

    // The brand's shared menu isn't one of theirs.
    Livewire::test(CreateCategory::class)
        ->fillForm(['menu' => 'brand:'.$this->kit->brand->id, 'name_en' => 'X', 'name_ar' => 'س'])
        ->call('create')
        ->assertHasFormErrors(['menu']);

    Livewire::test(ListProducts::class)
        ->assertTableActionHidden('suggest', $own)
        ->callTableAction('suggest', $this->kit->burger, ['message' => 'Add a spicy version.'])
        ->assertHasNoTableActionErrors();
    expect(AccessRequest::query()->sole())
        ->type->toBe(RequestType::Feature)
        ->branch_id->toBe($this->kit->north->id)
        ->payload->toBe(['product_id' => $this->kit->burger->id]);
});

it('hides another branch’s own menu from a branch manager', function () {
    app(BranchMenus::class)->separate($this->kit->south);
    $southDish = Product::withoutGlobalScopes()->where('branch_id', $this->kit->south->id)->first();
    $this->actingAs($this->branchManager);

    Livewire::test(ListProducts::class)
        ->assertCanSeeTableRecords([$this->kit->burger])
        ->assertCanNotSeeTableRecords([$southDish]);
});

it('sends a branch manager’s own-menu wish to HQ, and makes it on approval', function () {
    $this->actingAs($this->branchManager);

    Livewire::test(EditBranch::class, ['record' => $this->kit->north->getRouteKey()])
        ->callAction('ownMenu', ['message' => 'Our drive-thru needs its own combos.'])
        ->assertHasNoActionErrors();

    expect($this->kit->north->refresh()->menu_mode)->toBe(BranchMenus::SHARED);
    $request = AccessRequest::query()->sole();
    expect($request->type)->toBe(RequestType::OwnMenu);

    // While HQ decides, the page does not offer to ask again, and asking
    // anyway adds nothing.
    Livewire::test(EditBranch::class, ['record' => $this->kit->north->getRouteKey()])
        ->assertActionHidden('ownMenu')
        ->assertActionVisible('menuRequest');
    $again = app(BranchMenus::class)->makeOwn($this->branchManager, $this->kit->north, 'Again');
    expect($again?->id)->toBe($request->id)
        ->and(AccessRequest::query()->count())->toBe(1);

    app(AccessRequests::class)->approve($this->hq, $request);

    expect($request->refresh()->status)->toBe(RequestStatus::Approved)
        ->and($this->kit->north->refresh()->menu_mode)->toBe(BranchMenus::OWN)
        ->and(Product::withoutGlobalScopes()->where('branch_id', $this->kit->north->id)->count())->toBe(2);
});

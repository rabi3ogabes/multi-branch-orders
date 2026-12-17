<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\Role;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Orders\Enums\CouponType;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    Filament::setCurrentPanel('admin');
    $this->hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    $this->brandManager = User::factory()->staff(Role::BrandManager, $this->kit->company->id)->create()->refresh();
    $this->brandManager->managedBrands()->attach($this->kit->brand);
    $this->otherBrand = Brand::factory()->for($this->kit->company)->create();

    $this->code = fn (array $attrs) => Coupon::query()->create([
        'company_id' => $this->kit->company->id, 'code' => strtoupper(uniqid('C')), 'type' => CouponType::Percent, 'value' => 10, ...$attrs,
    ]);
    $this->companyWide = ($this->code)([]);
    $this->mine = ($this->code)(['brand_id' => $this->kit->brand->id]);
    $this->theirs = ($this->code)(['brand_id' => $this->otherBrand->id]);
    $this->personal = ($this->code)(['brand_id' => $this->kit->brand->id, 'customer_id' => Customer::for($this->kit->customer)->id, 'reason' => 'win_back']);
    $this->foreign = Coupon::query()->create(['company_id' => Company::factory()->create()->id, 'code' => 'FOREIGN', 'type' => CouponType::Fixed, 'value' => 500]);
});

it('lists HQ every public code of its company, and personal vouchers on request', function () {
    $this->actingAs($this->hq);

    Livewire::test(ListCoupons::class)
        ->assertCanSeeTableRecords([$this->companyWide, $this->mine, $this->theirs])
        ->assertCanNotSeeTableRecords([$this->personal, $this->foreign])
        ->filterTable('personal', true)
        ->assertCanSeeTableRecords([$this->personal]);

    $this->get('/admin/coupons')->assertOk();
    $this->get('/admin/coupons/create')->assertOk();
    $this->get('/admin/coupons/'.$this->mine->id.'/edit')->assertOk();
    $this->get('/admin/coupons/'.$this->foreign->id.'/edit')->assertNotFound();
    $this->get('/admin/coupons/'.$this->personal->id.'/edit')->assertForbidden();
});

it('shows a brand manager only their brands’ codes', function () {
    $this->actingAs($this->brandManager);

    Livewire::test(ListCoupons::class)
        ->assertCanSeeTableRecords([$this->mine])
        ->assertCanNotSeeTableRecords([$this->companyWide, $this->theirs, $this->foreign]);
    $this->get('/admin/coupons/'.$this->theirs->id.'/edit')->assertNotFound();
});

it('keeps branch staff out', function () {
    $this->actingAs($this->kit->northStaff);
    $this->get('/admin/coupons')->assertForbidden();
});

it('creates a branch-only BOGO code for some products', function () {
    $this->actingAs($this->hq);

    Livewire::test(CreateCoupon::class)
        ->fillForm([
            'code' => 'two4one',
            'type' => 'bogo',
            'min_subtotal' => '20',
            'brand_id' => $this->kit->brand->id,
        ])
        ->fillForm([
            'branch_id' => $this->kit->north->id,
            'product_ids' => [$this->kit->burger->id],
            'max_uses_per_customer' => 2,
            'first_order_only' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $coupon = Coupon::query()->where('code', 'TWO4ONE')->sole();
    expect($coupon->type)->toBe(CouponType::Bogo)
        ->and($coupon->value)->toBe(0)
        ->and($coupon->company_id)->toBe($this->kit->company->id)
        ->and($coupon->branch_id)->toBe($this->kit->north->id)
        ->and($coupon->product_ids)->toBe([$this->kit->burger->id])
        ->and($coupon->min_subtotal)->toBe(2000)
        ->and($coupon->first_order_only)->toBeTrue();
});

it('makes a brand manager pick one of their brands and edits a fixed amount in money', function () {
    $this->actingAs($this->brandManager);

    Livewire::test(CreateCoupon::class)
        ->fillForm(['code' => 'NOBRAND', 'type' => 'percent', 'value' => 10, 'brand_id' => null])
        ->call('create')
        ->assertHasFormErrors(['brand_id' => 'required']);

    Livewire::test(EditCoupon::class, ['record' => $this->mine->getRouteKey()])
        ->fillForm(['type' => 'fixed', 'amount' => '7.50'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($this->mine->refresh()->type)->toBe(CouponType::Fixed)->and($this->mine->value)->toBe(750);
});

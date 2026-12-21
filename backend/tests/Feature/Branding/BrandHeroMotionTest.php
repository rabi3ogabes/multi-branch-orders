<?php

use App\Domain\Branches\Enums\HeroMotion;
use App\Domain\Branches\Models\Brand;
use App\Domain\Identity\Enums\Role;
use App\Filament\Resources\Brands\Pages\EditBrand;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->brand = $this->kit->brand;
    $this->brand->update(['name_en' => 'Burger House', 'name_ar' => 'برجر هاوس', 'tagline_en' => null, 'tagline_ar' => null]);
});

function storefrontMotion(): mixed
{
    return test()->getJson('/api/v1/brands/burger-house/storefront?lat='.OrderKit::HOME['lat'].'&lng='.OrderKit::HOME['lng'])
        ->assertOk()
        ->json('data.brand.hero_motion');
}

it('guesses the piece from the brand name or tagline, in either language', function (array $fields, HeroMotion $motion) {
    $brand = Brand::factory()->for($this->kit->company)->make(['tagline_en' => null, 'tagline_ar' => null, ...$fields]);

    expect(HeroMotion::guess($brand))->toBe($motion);
})->with([
    'burger' => [['name_en' => 'Burger House', 'name_ar' => 'برجر هاوس'], HeroMotion::Burger],
    'pizza' => [['name_en' => 'Pizza Roma', 'name_ar' => 'بيتزا روما'], HeroMotion::Pizza],
    'sushi' => [['name_en' => 'Sushi Kumo', 'name_ar' => 'سوشي كومو'], HeroMotion::Sushi],
    'build your own' => [['name_en' => 'Craft Kitchen', 'name_ar' => 'كرافت كيتشن', 'tagline_en' => 'Build it your way, layer by layer.'], HeroMotion::Bowl],
    'arabic only' => [['name_en' => 'Bayt', 'name_ar' => 'بيت القهوة'], HeroMotion::Coffee],
    'nothing fits' => [['name_en' => 'Saffron Table', 'name_ar' => 'مائدة الزعفران'], HeroMotion::Cloche],
]);

it('sends the guessed piece with the storefront, and the chosen one once set', function () {
    expect(storefrontMotion())->toBe('burger');

    $this->brand->update(['hero_motion' => HeroMotion::Coffee]);
    expect(storefrontMotion())->toBe('coffee');

    // "None" leaves the cover photo alone.
    $this->brand->update(['hero_motion' => HeroMotion::None]);
    expect(storefrontMotion())->toBeNull();
});

it('lets HQ pick the piece on the brand form, or go back to automatic', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh());

    Livewire::test(EditBrand::class, ['record' => $this->brand->getRouteKey()])
        ->fillForm(['hero_motion' => 'sushi'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($this->brand->refresh()->hero_motion)->toBe(HeroMotion::Sushi);

    Livewire::test(EditBrand::class, ['record' => $this->brand->getRouteKey()])
        ->fillForm(['hero_motion' => null])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($this->brand->refresh()->hero_motion)->toBeNull();
});

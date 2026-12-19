<?php

use App\Domain\Branding\AppTheme;
use App\Domain\Branding\ThemePreset;
use App\Domain\Identity\Enums\Role;
use App\Domain\Shared\Settings\SettingDefinitions;
use App\Filament\Pages\AutomationSettings;
use App\Filament\Resources\AppThemes\AppThemeResource;
use App\Filament\Resources\AppThemes\Pages\CreateAppTheme;
use App\Filament\Resources\AppThemes\Pages\ListAppThemes;
use App\Filament\Resources\Branches\BranchResource;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\Branches\RelationManagers\ProductOverridesRelationManager;
use App\Filament\Resources\Brands\BrandResource;
use App\Filament\Resources\Brands\Pages\CreateBrand;
use App\Filament\Resources\Brands\Pages\ListBrands;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    Filament::setCurrentPanel('admin');
    $this->hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    $this->actingAs($this->hq);
    app()->setLocale('ar');
});

it('shows the brands screens in Arabic', function () {
    expect(BrandResource::getNavigationLabel())->toBe('العلامات');

    Livewire::test(ListBrands::class)->assertOk()
        ->assertSee('العلامة')
        ->assertSee('ظاهر')
        ->assertDontSee('Colour');

    Livewire::test(CreateBrand::class)->assertOk()
        ->assertSee('الهوية')
        ->assertSee('الاسم بالإنجليزي')
        ->assertSee('صورة الغلاف')
        ->assertDontSee('Cover photo');
});

it('shows the branches screens in Arabic', function () {
    expect(BranchResource::getNavigationLabel())->toBe('الفروع');

    Livewire::test(ListBranches::class)->assertOk()
        ->assertSee('مفتوح الحين')
        ->assertSee('قبول تلقائي')
        ->assertDontSee('Auto-accept');

    Livewire::test(EditBranch::class, ['record' => $this->kit->north->getRouteKey()])->assertOk()
        ->assertSee('التفاصيل')
        ->assertSee('التشغيل')
        ->assertSee('أوقات الدوام')
        ->assertSee('رابط تقييم قوقل')
        ->assertDontSee('Opening hours');

    Livewire::test(ProductOverridesRelationManager::class, ['ownerRecord' => $this->kit->north, 'pageClass' => EditBranch::class])
        ->assertOk()
        ->assertSee('سعر العلامة')
        ->assertSee('إضافة تخصيص');
});

it('shows the categories and products screens in Arabic', function () {
    Livewire::test(ListCategories::class)->assertOk()
        ->assertSee('القسم')
        ->assertSee('ظاهر');

    Livewire::test(CreateCategory::class)->assertOk()
        ->assertSee('ظاهر في المنيو');

    Livewire::test(ListProducts::class)->assertOk()
        ->assertSee('المنتج')
        ->assertSee('في المنيو')
        ->assertDontSee('On menu');

    Livewire::test(CreateProduct::class)->assertOk()
        ->assertSee('السعر والمطبخ')
        ->assertSee('وقت التحضير')
        ->assertSee('إضافة مجموعة خيارات')
        ->assertDontSee('Price &amp; kitchen', false);
});

it('names the list groups in Arabic: category for products, brand for categories', function () {
    $category = $this->kit->burger->category;
    $category->forceFill(['name_en' => 'Burgers', 'name_ar' => 'برجر'])->save();
    $this->kit->brand->forceFill(['name_en' => 'Burger House', 'name_ar' => 'بيت البرجر'])->save();

    Livewire::test(ListProducts::class)->assertOk()
        ->assertSeeInOrder(['القسم:', 'برجر'])
        ->assertDontSee('Category:');

    Livewire::test(ListCategories::class)->assertOk()
        ->assertSeeInOrder(['العلامة:', 'بيت البرجر'])
        ->assertDontSee('Brand:');
});

it('shows the coupons screens in Arabic', function () {
    Livewire::test(ListCoupons::class)->assertOk()
        ->assertSee('الكود')
        ->assertSee('يعطي');

    Livewire::test(CreateCoupon::class)->assertOk()
        ->assertSee('وين ينطبق')
        ->assertSee('أقل قيمة للطلب')
        ->assertSee('خصم بالنسبة')
        ->assertDontSee('Where it works');
});

it('shows the users screens in Arabic', function () {
    expect(UserResource::getNavigationLabel())->toBe('المستخدمون');

    Livewire::test(ListUsers::class)->assertOk()
        ->assertSee('آخر دخول')
        ->assertSee('مدير الإدارة العامة')
        ->assertDontSee('Last sign-in');

    Livewire::test(CreateUser::class)->assertOk()
        ->assertSee('الدور والصلاحيات')
        ->assertSee('كلمة المرور');
});

it('shows the event themes screens in Arabic', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 12:00', 'Asia/Qatar'));
    $theme = AppTheme::create([
        ...ThemePreset::NationalDay->look(), 'preset' => ThemePreset::NationalDay,
        'starts_at' => CarbonImmutable::parse('2026-12-15', 'Asia/Qatar')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-19', 'Asia/Qatar')->utc(),
    ]);

    expect(AppThemeResource::getNavigationLabel())->toBe('ثيمات المناسبات')
        ->and(AppThemeResource::status($theme))->toBe('شغّال الحين');

    Livewire::test(ListAppThemes::class)->assertOk()
        ->assertSee('جدولة مناسبات قطر للسنة')
        ->assertSee('شغّال الحين')
        ->assertDontSee('Live now');

    Livewire::test(CreateAppTheme::class)->assertOk()
        ->assertSee('المناسبة')
        ->assertSee('اليوم الوطني لقطر')
        ->assertSee('أيقونة التطبيق');

    CarbonImmutable::setTestNow();
});

it('shows the automation settings in Arabic', function () {
    Livewire::test(AutomationSettings::class)->assertOk()
        ->assertSee('الأتمتة')
        ->assertSee('تطبيق على')
        ->assertSee('قبول الطلبات تلقائيًا')
        ->assertSee('أجور السائقين')
        ->assertSee('حفظ التغييرات')
        ->assertDontSee('Accept orders automatically');
});

it('keeps English labels when the admin runs in English', function () {
    app()->setLocale('en');

    Livewire::test(AutomationSettings::class)->assertOk()
        ->assertSee('Automation')
        ->assertSee('Accept orders automatically')
        ->assertSee('Driver pay');

    Livewire::test(CreateBrand::class)->assertOk()->assertSee('Cover photo');
});

it('translates every automation setting in both languages', function () {
    foreach (['en', 'ar'] as $locale) {
        foreach (SettingDefinitions::all() as $key => $def) {
            foreach (["settings.{$key}.label", "settings.{$key}.help", "groups.{$def['group']}"] as $path) {
                expect(trans()->has("admin_automation.{$path}", $locale, false))->toBeTrue("{$locale}: admin_automation.{$path}");
            }
            if (isset($def['suffix'])) {
                expect(trans()->has("admin_automation.suffixes.{$def['suffix']}", $locale, false))->toBeTrue("{$locale}: suffix {$def['suffix']}");
            }
        }
    }
});

it('keeps the English and Arabic admin lang files in step', function (string $file) {
    $en = array_keys(Arr::dot(require lang_path("en/{$file}.php")));
    $ar = array_keys(Arr::dot(require lang_path("ar/{$file}.php")));

    expect(array_values(array_diff($en, $ar)))->toBe([], "missing in ar/{$file}.php")
        ->and(array_values(array_diff($ar, $en)))->toBe([], "missing in en/{$file}.php");
})->with(['admin_common', 'admin_catalog', 'admin_coupons', 'admin_users', 'admin_themes', 'admin_automation']);

<?php

use App\Domain\Branding\AppIcon;
use App\Domain\Branding\AppTheme;
use App\Domain\Branding\EverydayLook;
use App\Domain\Branding\ThemePreset;
use App\Domain\Identity\Enums\Role;
use App\Filament\Resources\AppThemes\Pages\CreateAppTheme;
use App\Filament\Resources\AppThemes\Pages\ListAppThemes;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    Filament::setCurrentPanel('admin');
    $this->hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    $this->theme = fn (ThemePreset $preset, string $from, string $to, array $attrs = []) => AppTheme::create([
        ...$preset->look(), 'preset' => $preset, 'starts_at' => CarbonImmutable::parse($from, 'Asia/Qatar')->utc(), 'ends_at' => CarbonImmutable::parse($to, 'Asia/Qatar')->utc(), ...$attrs,
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('gives the Sufra default when no event is on', function () {
    $this->getJson('/api/v1/app-theme')->assertOk()->assertExactJson(['data' => [
        'key' => 'default', 'name' => null, 'headline' => null,
        'colors' => ['primary' => '#8A1538', 'accent' => '#D4A24E'], 'icon' => 'default', 'ends_at' => null,
        'branded_refresh' => true,
    ]]);
});

it('lets HQ turn the Sufra mark on pull to refresh off and on again', function () {
    expect(app(EverydayLook::class)->brandedRefresh())->toBeTrue();

    Livewire::actingAs($this->hq)->test(ListAppThemes::class)
        ->mountAction('everydayLook')
        ->assertSchemaStateSet(['branded_refresh' => true], 'mountedActionSchema0')
        ->setActionData(['branded_refresh' => false])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(app(EverydayLook::class)->brandedRefresh())->toBeFalse()
        // The colours were left as they were.
        ->and(app(EverydayLook::class)->palette())->toBe('maroon_gold');
    $this->getJson('/api/v1/app-theme')->assertOk()->assertJsonPath('data.branded_refresh', false);

    // An event theme carries the same switch: it is not part of the event's look.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-12-18 12:00', 'Asia/Qatar'));
    ($this->theme)(ThemePreset::NationalDay, '2027-12-17', '2027-12-19');
    $this->getJson('/api/v1/app-theme')->assertJsonPath('data.key', fn (string $key) => str_starts_with($key, 'national_day'))
        ->assertJsonPath('data.branded_refresh', false);

    Livewire::actingAs($this->hq)->test(ListAppThemes::class)
        ->mountAction('everydayLook')
        ->assertSchemaStateSet(['branded_refresh' => false], 'mountedActionSchema0')
        ->setActionData(['branded_refresh' => true])
        ->callMountedAction();
    expect(app(EverydayLook::class)->brandedRefresh())->toBeTrue();
    $this->getJson('/api/v1/app-theme')->assertJsonPath('data.branded_refresh', true);
});

it('wears the live event, the shorter window winning, in the asked language', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-22 20:00', 'Asia/Qatar'));
    ($this->theme)(ThemePreset::Ramadan, '2027-02-07', '2027-03-10');
    $garangao = ($this->theme)(ThemePreset::Garangao, '2027-02-21', '2027-02-23');
    ($this->theme)(ThemePreset::NationalDay, '2027-02-01', '2027-03-30', ['is_active' => false]);

    $this->getJson('/api/v1/app-theme', ['Accept-Language' => 'ar'])->assertOk()
        ->assertJsonPath('data.key', 'garangao-'.$garangao->id)
        ->assertJsonPath('data.headline', 'قرنقعوه قرقاعوه! حلاوة للصغار')
        ->assertJsonPath('data.colors.primary', '#6B2FA3')
        ->assertJsonPath('data.icon', 'ramadan');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-01 12:00', 'Asia/Qatar'));
    expect(AppTheme::current()?->preset)->toBe(ThemePreset::Ramadan);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-10 00:00', 'Asia/Qatar'));
    expect(AppTheme::current())->toBeNull();
});

it('knows when each Qatar occasion comes next', function () {
    $from = CarbonImmutable::parse('2026-12-18 10:00', 'Asia/Qatar');
    $fmt = fn (?array $w) => $w === null ? null : $w[0]->format('Y-m-d').' → '.$w[1]->format('Y-m-d');

    expect($fmt(ThemePreset::NationalDay->nextWindow($from)))->toBe('2026-12-11 → 2026-12-19')
        ->and($fmt(ThemePreset::SportDay->nextWindow($from)))->toBe('2027-02-09 → 2027-02-10')
        ->and($fmt(ThemePreset::Ramadan->nextWindow($from)))->toBe('2027-02-07 → 2027-03-10')
        ->and($fmt(ThemePreset::Garangao->nextWindow($from)))->toBe('2027-02-21 → 2027-02-23')
        ->and($fmt(ThemePreset::EidAlFitr->nextWindow($from)))->toBe('2027-03-10 → 2027-03-13')
        ->and($fmt(ThemePreset::NewYear->nextWindow($from)))->toBe('2026-12-31 → 2027-01-02')
        ->and(ThemePreset::Custom->nextWindow($from))->toBeNull();
});

it('plans the Qatar year once, keeping what is already planned', function () {
    $from = CarbonImmutable::parse('2026-12-18 10:00', 'Asia/Qatar');

    expect(AppTheme::planYear($from))->toBe(7)
        ->and(AppTheme::planYear($from))->toBe(0)
        ->and(AppTheme::current($from)?->preset)->toBe(ThemePreset::NationalDay)
        ->and(AppTheme::current($from)?->icon)->toBe(AppIcon::NationalDay);
});

it('lets HQ plan the year and create a theme from an occasion', function () {
    $this->actingAs($this->hq);

    Livewire::test(ListAppThemes::class)->callAction('planYear')->assertNotified();
    expect(AppTheme::count())->toBeGreaterThan(0);

    Livewire::test(CreateAppTheme::class)
        ->fillForm(['preset' => 'custom'])
        ->fillForm([
            'name_en' => 'Lusail Food Festival', 'name_ar' => 'مهرجان لوسيل للطعام',
            'headline_en' => 'Festival week: try something new', 'primary_color' => '#123456', 'accent_color' => '#ABCDEF',
            'icon' => 'eid', 'starts_at' => '2027-04-01 00:00:00', 'ends_at' => '2027-04-08 00:00:00', 'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(AppTheme::where('name_en', 'Lusail Food Festival')->sole())
        ->preset->toBe(ThemePreset::Custom)
        ->icon->toBe(AppIcon::Eid);

    $this->get('/admin/app-themes')->assertOk()->assertSee('Plan the Qatar year');
    $this->get('/admin/app-themes/create')->assertOk()->assertSee('App icon on Android');
});

it('keeps event themes away from everyone but HQ', function () {
    $manager = User::factory()->staff(Role::BrandManager, $this->kit->company->id)->create();
    $this->actingAs($manager)->get('/admin/app-themes')->assertForbidden();
});

it('dresses the website home in the live event', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 12:00', 'Asia/Qatar'));
    ($this->theme)(ThemePreset::NationalDay, '2026-12-11', '2026-12-19');

    $this->get('/?lang=en')->assertOk()
        ->assertSee('<meta name="theme-color" content="#8A1538">', false)
        ->assertSee('Happy National Day, Qatar');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-20 12:00', 'Asia/Qatar'));
    $this->get('/?lang=en')->assertOk()->assertDontSee('Happy National Day, Qatar');
});

it('lets HQ set the everyday look, which the app and website wear outside events', function () {
    Livewire::actingAs($this->hq)->test(ListAppThemes::class)
        ->mountAction('everydayLook')
        ->assertSchemaStateSet(['palette' => 'maroon_gold', 'primary' => '#8A1538', 'accent' => '#D4A24E'], 'mountedActionSchema0')
        ->setActionData(['palette' => 'pearl_teal', 'primary' => '#0F6E6E', 'accent' => '#E3B04B'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(app(EverydayLook::class)->palette())->toBe('pearl_teal');
    $this->getJson('/api/v1/app-theme')->assertOk()
        ->assertJsonPath('data.key', 'default')
        ->assertJsonPath('data.colors', ['primary' => '#0F6E6E', 'accent' => '#E3B04B']);
    expect((string) $this->get('/?lang=en')->getContent())->toContain('--brand:#0F6E6E');

    // A live event still takes over inside its dates.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-12-18 12:00', 'Asia/Qatar'));
    ($this->theme)(ThemePreset::NationalDay, '2027-12-17', '2027-12-19');
    $this->getJson('/api/v1/app-theme')->assertJsonPath('data.colors.primary', ThemePreset::NationalDay->look()['primary_color']);
});

it('refuses a main colour too light for white text, and resets to maroon and gold', function () {
    Livewire::actingAs($this->hq)->test(ListAppThemes::class)
        ->callAction('everydayLook', ['palette' => 'custom', 'primary' => '#F5E6A3', 'accent' => '#D4A24E'])
        ->assertHasActionErrors(['primary']);
    expect(app(EverydayLook::class)->palette())->toBe('maroon_gold');

    app(EverydayLook::class)->save('#26304A', '#D9A441');
    Livewire::actingAs($this->hq)->test(ListAppThemes::class)
        ->mountAction('everydayLook')
        ->callMountedAction(['reset' => true]);
    expect(app(EverydayLook::class)->colors())->toBe(['primary' => '#8A1538', 'accent' => '#D4A24E']);
});

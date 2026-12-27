<?php

use App\Domain\Shared\Settings\Setting;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use App\Filament\Pages\AutomationSettings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\World;

uses(RefreshDatabase::class);

/*
 * The page shows ~100 settings, and each one asks which brands and branches
 * the person may tune. Those are worked out once per request, not per field.
 */

beforeEach(function () {
    $this->world = World::build();
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->world->hq);
});

/** @param  Closure(): mixed  $work */
function queriesIn(Closure $work): int
{
    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $work();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('opens without a query per setting', function () {
    $this->get('/admin/automation-settings')->assertOk();

    expect(queriesIn(fn () => $this->get('/admin/automation-settings')->assertOk()))->toBeLessThan(30);
});

it('writes only the settings that changed', function () {
    $brand = $this->world->brands['a'];
    $page = Livewire::test(AutomationSettings::class)->set('scope', 'brand:'.$brand->id)
        ->set('data.dispatch__offer_timeout_seconds', 45);

    expect(queriesIn(fn () => $page->call('save')->assertHasNoErrors()))->toBeLessThan(30)
        ->and(Setting::query()->count())->toBe(1);

    // Saving again as it is changes nothing.
    $before = Setting::query()->sole();
    $this->travel(1)->minutes();
    $page->call('save')->assertHasNoErrors();
    expect(Setting::query()->sole()->updated_at->equalTo($before->updated_at))->toBeTrue();

    // A new value replaces it, and the inherited one takes it away.
    $scope = new SettingScope($brand->company_id, $brand->id);
    $service = app(SettingsService::class);
    $page->set('data.dispatch__offer_timeout_seconds', 50)->call('save')->assertHasNoErrors();
    expect($service->get('dispatch.offer_timeout_seconds', $scope))->toBe(50)
        ->and($service->sourceOf('dispatch.offer_timeout_seconds', $scope))->toBe(SettingLevel::Brand);

    $page->set('data.dispatch__offer_timeout_seconds', 30)->call('save')->assertHasNoErrors();
    expect(Setting::query()->count())->toBe(0);
});

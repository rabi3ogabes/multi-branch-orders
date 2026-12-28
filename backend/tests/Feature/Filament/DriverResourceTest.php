<?php

use App\Domain\Branches\Models\Company;
use App\Domain\Drivers\Enums\CashEntryType;
use App\Domain\Drivers\Enums\Vehicle;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverCashEntry;
use App\Domain\Drivers\Models\DriverShift;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Device;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use App\Filament\Pages\AutomationSettings;
use App\Filament\Resources\Drivers\Pages\CreateDriver;
use App\Filament\Resources\Drivers\Pages\EditDriver;
use App\Filament\Resources\Drivers\Pages\ListDrivers;
use App\Filament\Resources\Drivers\RelationManagers\ShiftsRelationManager;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    Filament::setCurrentPanel('admin');
    $this->hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();

    $this->available = $this->kit->driver(24.7010, 46.7000, ['cash_in_hand' => 12500]);
    $this->offline = $this->kit->driver(24.7020, 46.7000, ['status' => 'offline']);
    $this->otherDriver = Driver::factory()->for(Company::factory()->create())->create();
});

it('lists the company drivers only, filtered by status', function () {
    $this->actingAs($this->hq);

    Livewire::test(ListDrivers::class)
        ->assertCanSeeTableRecords([$this->available, $this->offline])
        ->assertCanNotSeeTableRecords([$this->otherDriver])
        ->assertTableColumnFormattedStateSet('cash_in_hand', 'SAR 125.00', $this->available)
        ->filterTable('status', 'available')
        ->assertCanSeeTableRecords([$this->available])
        ->assertCanNotSeeTableRecords([$this->offline]);

    $this->get('/admin/drivers')->assertOk();
    $this->get('/admin/drivers/'.$this->available->id.'/edit')->assertOk();
    $this->get('/admin/drivers/'.$this->otherDriver->id.'/edit')->assertNotFound();
});

it('shows which app version each driver runs, and who has to update', function () {
    config(['platform.driver_app.min_version' => '1.0.94']);
    $phone = fn (Driver $driver, string $app, ?string $version, int $minutesAgo) => Device::query()->create([
        'user_id' => $driver->user_id, 'fcm_token' => fake()->uuid(), 'platform' => 'android',
        'app' => $app, 'app_version' => $version, 'last_seen_at' => now()->subMinutes($minutesAgo),
    ]);
    // The phone used last counts, and only the driver app.
    $phone($this->available, 'driver', '0.1.0', 600);
    $phone($this->available, 'driver', '1.0.100', 5);
    $phone($this->offline, 'driver', '1.0.93', 5);
    $silent = $this->kit->driver(24.7030, 46.7000);
    $phone($silent, 'customer', '1.0.95', 5);
    $unknown = $this->kit->driver(24.7040, 46.7000);
    $phone($unknown, 'driver', null, 5);
    $this->actingAs($this->hq);

    Livewire::test(ListDrivers::class)
        ->assertTableColumnStateSet('app', '1.0.100', $this->available)
        ->assertTableColumnStateSet('app', '1.0.93 · update', $this->offline)
        ->assertTableColumnStateSet('app', 'No alerts', $silent)
        ->assertTableColumnStateSet('app', 'Version unknown', $unknown)
        ->assertSee('Install 1.0.94 or newer');
});

it('keeps drivers to HQ admins', function () {
    $this->actingAs($this->kit->manager($this->kit->north))->get('/admin/drivers')->assertForbidden();

    $brandManager = User::factory()->staff(Role::BrandManager, $this->kit->company->id)->create();
    $brandManager->managedBrands()->attach($this->kit->brand);
    $this->actingAs($brandManager)->get('/admin/drivers')->assertForbidden();
});

it('edits vehicle, cash limit in major units and active, nothing else', function () {
    $this->actingAs($this->hq);

    Livewire::test(EditDriver::class, ['record' => $this->available->getRouteKey()])
        ->assertSchemaStateSet(['vehicle' => 'motorbike', 'active' => true])
        ->fillForm(['vehicle' => 'car', 'cash_limit' => '150.50', 'active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    $driver = $this->available->refresh();
    expect($driver->vehicle)->toBe(Vehicle::Car)
        ->and($driver->cash_limit)->toBe(15050)
        ->and($driver->active)->toBeFalse()
        ->and($driver->cash_in_hand)->toBe(12500)
        ->and($driver->status->value)->toBe('available');
});

it('creates a profile for a driver account that has none', function () {
    $newcomer = User::factory()->driver()->create(['name' => 'Saeed', 'company_id' => null]);
    $this->actingAs($this->hq);

    Livewire::test(ListDrivers::class)->assertActionVisible('create');

    Livewire::test(CreateDriver::class)
        ->assertFormFieldExists('user_id')
        ->fillForm(['user_id' => $this->available->user_id, 'vehicle' => 'car'])
        ->call('create')
        ->assertHasFormErrors(['user_id']);

    Livewire::test(CreateDriver::class)
        ->fillForm(['user_id' => $newcomer->id, 'vehicle' => 'bicycle', 'cash_limit' => '200', 'active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $driver = Driver::query()->where('user_id', $newcomer->id)->sole();
    expect($driver->company_id)->toBe($this->kit->company->id)
        ->and($driver->status->value)->toBe('offline')
        ->and($driver->vehicle)->toBe(Vehicle::Bicycle)
        ->and($driver->cash_limit)->toBe(20000);

    // Every driver account has a profile now: no dead "New driver" button.
    Livewire::test(ListDrivers::class)->assertActionHidden('create');
});

it('reconciles an ended shift through the cash ledger', function () {
    $shift = DriverShift::query()->create([
        'driver_id' => $this->available->id, 'company_id' => $this->kit->company->id,
        'started_at' => CarbonImmutable::now()->subHours(9), 'ended_at' => CarbonImmutable::now()->subHour(),
        'cash_collected' => 12500,
    ]);
    $open = DriverShift::query()->findOrFail($this->available->current_shift_id);
    $this->actingAs($this->hq);

    $manager = Livewire::test(ShiftsRelationManager::class, ['ownerRecord' => $this->available, 'pageClass' => EditDriver::class])
        ->assertCanSeeTableRecords([$shift, $open])
        ->assertActionDisabled(TestAction::make('reconcile')->table($open))
        ->assertActionEnabled(TestAction::make('reconcile')->table($shift))
        ->mountAction(TestAction::make('reconcile')->table($shift))
        ->assertSchemaStateSet(['amount' => '125.00'])
        ->setActionData(['amount' => '120.00', 'notes' => 'Short by 5'])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified(__('dispatch_admin.shifts.reconciled_done'));

    $shift->refresh();
    expect($shift->isReconciled())->toBeTrue()
        ->and($shift->reconciled_by)->toBe($this->hq->id)
        ->and($shift->cash_handed_in)->toBe(12000)
        ->and($shift->notes)->toBe('Short by 5')
        ->and($this->available->refresh()->cash_in_hand)->toBe(500)
        ->and(DriverCashEntry::query()->where('shift_id', $shift->id)->sole())
        ->type->toBe(CashEntryType::HandedIn)
        ->amount->toBe(-12000);

    $manager->assertActionDisabled(TestAction::make('reconcile')->table($shift));
});

it('saves peak hours as a validated text setting', function () {
    $this->actingAs($this->hq);
    $service = app(SettingsService::class);
    $scope = new SettingScope($this->kit->company->id);

    $page = Livewire::test(AutomationSettings::class)
        ->assertSet('scope', 'company:'.$this->kit->company->id)
        ->assertSee('Driver pay')
        ->assertFormFieldExists('driver_pay__peak_hours')
        ->assertFormFieldExists('dispatch__reassign_offline_seconds')
        ->assertSchemaStateSet(['driver_pay__peak_hours' => '12-14,19-23']);

    $page->set('data.driver_pay__peak_hours', '25-26')->call('save')->assertHasErrors(['data.driver_pay__peak_hours']);
    $page->set('data.driver_pay__peak_hours', 'lunch')->call('save')->assertHasErrors(['data.driver_pay__peak_hours']);
    expect($service->sourceOf('driver_pay.peak_hours', $scope))->toBeNull();

    $page->set('data.driver_pay__peak_hours', '11-15, 18-24')->call('save')->assertHasNoErrors();
    expect($service->get('driver_pay.peak_hours', $scope))->toBe('11-15,18-24')
        ->and($service->sourceOf('driver_pay.peak_hours', $scope))->toBe(SettingLevel::Company);

    // Saving the inherited value again drops the override.
    $page->set('data.driver_pay__peak_hours', '12-14,19-23')->call('save')->assertHasNoErrors();
    expect($service->sourceOf('driver_pay.peak_hours', $scope))->toBeNull();
});

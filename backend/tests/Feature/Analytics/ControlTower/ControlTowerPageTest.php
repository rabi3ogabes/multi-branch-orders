<?php

use App\Domain\Analytics\ControlTower\AlertFeed;
use App\Domain\Analytics\ControlTower\ControlTowerAccess;
use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Analytics\ControlTower\Models\ControlTowerAlert;
use App\Domain\Customers\Models\Customer;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Models\Order;
use App\Filament\Pages\ControlTower;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\World;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
    Filament::setCurrentPanel('admin');
    $this->world = World::build();
    $this->feed = app(AlertFeed::class);

    // One alert per branch of the company, plus a driver alert and another company's alert.
    $this->alerts = [];
    foreach (['a1', 'a2', 'b1'] as $key) {
        $branch = $this->world->branches[$key];
        $branch->forceFill(['name_en' => 'Branch '.strtoupper($key)])->save();
        $this->alerts[$key] = $this->feed->record(AlertKind::RejectionSpike, AlertSeverity::Critical, $branch->company_id, $branch->brand_id, $branch->id,
            replace: ['branch' => $branch->name_en, 'rate' => 40, 'baseline' => '5%', 'lost' => 4, 'orders' => 10, 'hours' => 3]);
    }
    $driverUser = User::factory()->driver()->create(['name' => 'Fahad']);
    $driver = Driver::query()->create(['user_id' => $driverUser->id, 'company_id' => $this->world->company->id, 'status' => 'available', 'last_lat' => 24.7, 'last_lng' => 46.7, 'last_seen_at' => CarbonImmutable::now()]);
    $this->alerts['driver'] = $this->feed->record(AlertKind::DriverDelays, AlertSeverity::Warning, $this->world->company->id, driverId: $driver->id,
        replace: ['driver' => 'Fahad', 'count' => 3, 'late' => 2, 'slow' => 1, 'hours' => 12]);
    $x1 = $this->world->branches['x1'];
    $this->alerts['x1'] = $this->feed->record(AlertKind::RejectionSpike, AlertSeverity::Critical, $x1->company_id, $x1->brand_id, $x1->id,
        replace: ['branch' => 'Elsewhere', 'rate' => 40, 'baseline' => '5%', 'lost' => 4, 'orders' => 10, 'hours' => 3]);
});

it('opens for HQ, brand and branch managers, and no one else', function () {
    foreach (['hq', 'brandManager', 'branchManager'] as $who) {
        $this->actingAs($this->world->{$who})->get('/admin/control-tower')
            ->assertOk()
            ->assertSee(__('control_tower.title'))
            ->assertSee(__('control_tower.tiles.late'))
            ->assertSee(__('control_tower.feed.title'));
    }

    $this->actingAs($this->world->staff)->get('/admin/control-tower')->assertForbidden();
    $this->actingAs($this->world->customer)->get('/admin/control-tower')->assertForbidden();
});

it('shows each viewer the alerts of their own scope only', function () {
    $this->actingAs($this->world->hq)->get('/admin/control-tower')
        ->assertSee('Branch A1 is losing orders')->assertSee('Branch B1 is losing orders')
        ->assertSee('Fahad keeps running late')
        ->assertDontSee('Elsewhere');

    $this->actingAs($this->world->brandManager)->get('/admin/control-tower')
        ->assertSee('Branch A1 is losing orders')->assertSee('Branch A2 is losing orders')
        ->assertDontSee('Branch B1 is losing orders')
        ->assertDontSee('Fahad keeps running late');

    $this->actingAs($this->world->branchManager)->get('/admin/control-tower')
        ->assertSee('Branch A1 is losing orders')
        ->assertDontSee('Branch A2 is losing orders');
});

it('renders the feed and labels in Arabic', function () {
    $this->world->branches['a1']->forceFill(['name_ar' => 'فرع العليا'])->save();
    $this->world->hq->forceFill(['locale' => 'ar'])->save();
    app()->setLocale('ar');

    $html = Livewire::actingAs($this->world->hq)->test(ControlTower::class)->html();

    expect($html)->toContain('برج المراقبة')->toContain('فرع العليا يخسر طلبات');
});

it('acknowledges an alert from the feed and hides it from the open list', function () {
    $this->actingAs($this->world->brandManager);
    $alert = $this->alerts['a1'];

    Livewire::test(ControlTower::class)
        ->assertSee('Branch A1 is losing orders')
        ->callAction(TestAction::make('acknowledge')->arguments(['alert' => $alert->id]))
        ->assertNotified(__('control_tower.feed.acknowledged_toast'))
        ->assertDontSee('Branch A1 is losing orders')
        ->call('toggleAcknowledged')
        ->assertSee('Branch A1 is losing orders')
        ->assertSee(e($this->world->brandManager->name), false);

    expect($alert->refresh()->acknowledged_by)->toBe($this->world->brandManager->id);
});

it('cannot acknowledge an alert outside the viewer’s scope', function () {
    $this->actingAs($this->world->branchManager);

    foreach (['b1', 'driver', 'x1'] as $key) {
        expect(app(ControlTowerAccess::class)->alerts($this->world->branchManager)->find($this->alerts[$key]->id))->toBeNull();
        try {
            Livewire::test(ControlTower::class)->callAction(TestAction::make('acknowledge')->arguments(['alert' => $this->alerts[$key]->id]));
        } catch (Throwable) {
            // The lookup fails (404) before anything is written.
        }
    }

    expect(ControlTowerAlert::query()->whereNotNull('acknowledged_at')->count())->toBe(0);
});

it('feeds the map with the viewer’s branches by status and the company’s drivers', function () {
    $a1 = $this->world->branches['a1'];
    $a1->forceFill(['status' => 'busy'])->save();
    Order::query()->create([
        'code' => Order::newCode(), 'company_id' => $a1->company_id, 'brand_id' => $a1->brand_id, 'branch_id' => $a1->id, 'original_branch_id' => $a1->id,
        'customer_id' => Customer::for($this->world->customer)->id, 'type' => 'pickup', 'status' => 'preparing',
        'subtotal' => 2500, 'total' => 2500, 'currency' => 'SAR', 'payment_method' => 'cash', 'payment_status' => 'pending',
        'predicted_prep_min' => 10, 'quoted_eta_min' => 20, 'promised_at' => CarbonImmutable::now()->subMinute(),
        'idempotency_key' => 'ct-map', 'request_hash' => 'x',
    ]);
    $this->actingAs($this->world->brandManager);

    $data = Livewire::test(ControlTower::class)->instance()->mapData();
    $branches = collect($data['branches'])->keyBy('id');

    expect($branches->keys()->all())->toBe([$a1->id, $this->world->branches['a2']->id])
        ->and($branches[$a1->id]['status'])->toBe('busy')
        ->and($branches[$a1->id]['color'])->toBe(ControlTower::BRANCH_COLORS['busy'])
        ->and([$branches[$a1->id]['active'], $branches[$a1->id]['late']])->toBe([1, 1])
        ->and(collect($data['drivers'])->pluck('name')->all())->toBe(['Fahad']);

    Livewire::test(ControlTower::class)
        ->call('refresh')
        ->assertDispatched('control-tower-map', fn (string $event, array $params) => count($params['data']['branches']) === 2)
        ->call('setLevel', 'brands')
        ->assertSet('level', 'brands')
        ->assertSee(__('control_tower.table.brand'));
});

it('shows the all-clear state when nothing is open', function () {
    ControlTowerAlert::query()->update(['acknowledged_at' => CarbonImmutable::now(), 'acknowledged_by' => $this->world->hq->id]);

    $this->actingAs($this->world->hq)->get('/admin/control-tower')
        ->assertOk()
        ->assertSee(__('control_tower.feed.empty_title'))
        ->assertDontSee('is losing orders');
});

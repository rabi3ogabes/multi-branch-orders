<?php

use App\Domain\Analytics\ControlTower\ControlTowerAccess;
use App\Domain\Analytics\ControlTower\ControlTowerScope;
use App\Domain\Analytics\ControlTower\ControlTowerSnapshot;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;
use Tests\Support\World;

uses(RefreshDatabase::class);

/*
| Now is 2026-12-20 12:00 UTC = 15:00 in Riyadh, so a Riyadh branch's
| "today" started at 2026-12-19 21:00 UTC.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
    $this->kit = OrderKit::build();
    $this->at = fn (string $time) => CarbonImmutable::parse($time, 'UTC');
    $this->scope = fn () => new ControlTowerScope($this->kit->company->id, [$this->kit->north->id, $this->kit->south->id], true);
});

function seedControlTowerDay(object $t): void
{
    $kit = $t->kit;
    $at = $t->at;
    $n = $kit->north;

    // Delivered on time: waited 60 s for accept.
    $kit->order($n, ['status' => 'delivered', 'total' => 5000, 'created_at' => $at('2026-12-20 10:00'), 'pending_since' => $at('2026-12-20 10:00'),
        'accepted_at' => $at('2026-12-20 10:01'), 'promised_at' => $at('2026-12-20 10:40'), 'delivered_at' => $at('2026-12-20 10:35')]);
    // Delivered late: waited 180 s.
    $kit->order($n, ['status' => 'delivered', 'total' => 7000, 'created_at' => $at('2026-12-20 09:00'), 'pending_since' => $at('2026-12-20 09:00'),
        'accepted_at' => $at('2026-12-20 09:03'), 'promised_at' => $at('2026-12-20 09:40'), 'delivered_at' => $at('2026-12-20 09:55')]);
    // In the kitchen, past its promised time: waited 30 s.
    $kit->order($n, ['status' => 'preparing', 'total' => 3000, 'created_at' => $at('2026-12-20 11:30'), 'pending_since' => $at('2026-12-20 11:30'),
        'accepted_at' => $at('2026-12-20 11:30:30'), 'promised_at' => $at('2026-12-20 11:50'), 'delivered_at' => null]);
    // Ringing, not late yet.
    $kit->order($n, ['status' => 'pending_acceptance', 'total' => 2000, 'created_at' => $at('2026-12-20 11:58'), 'pending_since' => $at('2026-12-20 11:58'),
        'promised_at' => $at('2026-12-20 12:30'), 'delivered_at' => null]);
    // Rejected today: counts as an order, brings no revenue.
    $kit->order($n, ['status' => 'rejected', 'total' => 4000, 'created_at' => $at('2026-12-20 11:00'), 'cancelled_at' => $at('2026-12-20 11:02'), 'delivered_at' => null]);
    // Yesterday (local), all of it.
    $kit->order($n, ['status' => 'delivered', 'total' => 9900, 'created_at' => $at('2026-12-19 18:00'), 'accepted_at' => $at('2026-12-19 18:01'),
        'promised_at' => $at('2026-12-19 19:00'), 'delivered_at' => $at('2026-12-19 18:40')]);
    // Placed and accepted yesterday (local), delivered late today.
    $kit->order($n, ['status' => 'delivered', 'total' => 8800, 'created_at' => $at('2026-12-19 20:30'), 'pending_since' => $at('2026-12-19 20:30'),
        'accepted_at' => $at('2026-12-19 20:31'), 'promised_at' => $at('2026-12-19 21:05'), 'delivered_at' => $at('2026-12-19 21:10')]);

    // South: one just placed.
    $kit->order($kit->south, ['status' => 'placed', 'total' => 1000, 'created_at' => $at('2026-12-20 11:59:30'), 'delivered_at' => null]);
}

it('reconciles the live KPIs with the raw orders and drivers', function () {
    seedControlTowerDay($this);
    $available = $this->kit->driver();
    $busy = $this->kit->driver(overrides: ['status' => 'on_trip']);
    $this->kit->driver(overrides: ['status' => 'offline']);
    Trip::query()->create([
        'company_id' => $this->kit->company->id, 'branch_id' => $this->kit->north->id, 'driver_id' => $busy->id,
        'status' => TripStatus::Assigned, 'dispatch_at' => CarbonImmutable::now(), 'search_radius_km' => 3, 'assigned_at' => CarbonImmutable::now(),
    ]);
    // Another company's driver never counts.
    Driver::factory()->for(Company::factory()->create())->availableAt(24.7, 46.7)->create();

    $snapshot = app(ControlTowerSnapshot::class)->build(($this->scope)());
    $north = $snapshot->branch($this->kit->north->id)->figures;
    $south = $snapshot->branch($this->kit->south->id)->figures;

    expect([$north->active, $north->late, $north->unaccepted, $north->driversBusy])->toBe([2, 1, 1, 1])
        ->and([$north->accepted, $north->avgAcceptSeconds()])->toBe([3, 90])
        ->and([$north->delivered, $north->onTime, $north->onTimePercent()])->toBe([3, 1, 33.3])
        ->and([$north->ordersToday, $north->revenue])->toBe([5, 17000])
        ->and([$south->active, $south->late, $south->unaccepted, $south->ordersToday, $south->revenue])->toBe([1, 0, 1, 1, 1000]);

    $totals = $snapshot->totals;
    expect([$totals->active, $totals->late, $totals->unaccepted, $totals->revenue, $totals->ordersToday])->toBe([3, 1, 2, 18000, 6])
        ->and([$totals->driversOnline, $totals->driversBusy])->toBe([2, 1])
        ->and($snapshot->currency)->toBe('SAR')
        ->and($snapshot->brand($this->kit->brand->id)->figures->revenue)->toBe(18000);

    // The same figures straight from the table.
    $midnight = ($this->at)('2026-12-19 21:00');
    $raw = Order::withoutGlobalScopes();
    $lost = [OrderStatus::Rejected, OrderStatus::CancelledByCustomer, OrderStatus::CancelledByBranch, OrderStatus::FailedDelivery, OrderStatus::Refunded];
    expect((int) (clone $raw)->where('created_at', '>=', $midnight)->whereNotIn('status', array_map(fn ($s) => $s->value, $lost))->sum('total'))->toBe($totals->revenue)
        ->and((clone $raw)->whereIn('status', array_map(fn ($s) => $s->value, OrderStatus::active()))->where('promised_at', '<', CarbonImmutable::now())->count())->toBe($totals->late)
        ->and((clone $raw)->whereIn('status', ['placed', 'pending_acceptance'])->count())->toBe($totals->unaccepted)
        ->and(Driver::query()->where('company_id', $this->kit->company->id)->whereIn('status', ['available', 'on_trip'])->count())->toBe($totals->driversOnline);
});

it('uses each branch’s own calendar day', function () {
    $this->kit->south->forceFill(['timezone' => 'UTC'])->save();
    // 22:00 UTC yesterday: today in Riyadh (01:00), yesterday in UTC.
    foreach ([$this->kit->north, $this->kit->south] as $branch) {
        $this->kit->order($branch, ['status' => 'delivered', 'total' => 1500, 'created_at' => ($this->at)('2026-12-19 22:00'), 'delivered_at' => ($this->at)('2026-12-19 22:30')]);
    }

    $snapshot = app(ControlTowerSnapshot::class)->build(($this->scope)());

    expect($snapshot->branch($this->kit->north->id)->figures->revenue)->toBe(1500)
        ->and($snapshot->branch($this->kit->south->id)->figures->revenue)->toBe(0);
});

it('shows each branch’s live status and leaves out branches outside the scope', function () {
    $this->kit->north->forceFill(['status' => BranchStatus::Paused, 'paused_until' => CarbonImmutable::now()->addMinutes(5)])->save();
    $this->kit->order($this->kit->south, ['status' => 'preparing', 'created_at' => CarbonImmutable::now()]);

    $snapshot = app(ControlTowerSnapshot::class)->build(new ControlTowerScope($this->kit->company->id, [$this->kit->north->id]));

    expect($snapshot->branches)->toHaveCount(1)
        ->and($snapshot->branches[0]->status)->toBe(BranchStatus::Paused)
        ->and($snapshot->totals->active)->toBe(0)
        ->and(app(ControlTowerSnapshot::class)->build(new ControlTowerScope($this->kit->company->id, []))->branches)->toBe([]);
});

it('scopes the view to the viewer’s company, brands or branches', function () {
    $world = World::build();
    $access = app(ControlTowerAccess::class);
    $ids = fn (string ...$keys) => array_map(fn (string $k) => $world->branches[$k]->id, $keys);

    expect($access->scope($world->hq)->branchIds)->toBe($ids('a1', 'a2', 'b1', 'b2'))
        ->and($access->scope($world->hq)->companyWide)->toBeTrue()
        ->and($access->scope($world->brandManager)->branchIds)->toBe($ids('a1', 'a2'))
        ->and($access->scope($world->branchManager)->branchIds)->toBe($ids('a1'))
        ->and($access->scope($world->branchManager)->companyWide)->toBeFalse()
        ->and($access->canView($world->hq))->toBeTrue()
        ->and($access->canView($world->brandManager))->toBeTrue()
        ->and($access->canView($world->branchManager))->toBeTrue()
        ->and($access->canView($world->staff))->toBeFalse()
        ->and($access->canView($world->customer))->toBeFalse()
        ->and($access->canView($world->driver))->toBeFalse();

    // A brand added later shows up for HQ only.
    $brand = Brand::factory()->for($world->company)->create(['slug' => 'late-brand']);
    $branch = Branch::factory()->for($brand)->create(['slug' => 'late-branch']);
    expect($access->scope($world->hq)->branchIds)->toContain($branch->id)
        ->and($access->scope($world->brandManager)->branchIds)->not->toContain($branch->id);
});

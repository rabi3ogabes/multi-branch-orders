<?php

use App\Domain\Analytics\Anomalies\AnomalyDetector;
use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Analytics\ControlTower\Models\ControlTowerAlert;
use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Identity\Enums\Role;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Orders\Models\Rating;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Notifications\Fakes\FakeWhatsApp;
use Tests\Feature\Notifications\Fakes\RecordingPush;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
    $this->kit = OrderKit::build();
    $this->push = RecordingPush::install($this->app);
    FakeWhatsApp::install($this->app);
    Mail::fake();

    $this->branchManager = $this->kit->manager($this->kit->north);
    $this->brandManager = User::factory()->staff(Role::BrandManager, $this->kit->company->id)->create()->refresh();
    $this->brandManager->managedBrands()->attach($this->kit->brand);
    $this->hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();

    $this->sweep = fn () => app(AnomalyDetector::class)->sweep();
    $this->notified = fn () => NotificationLog::query()->where('event', 'manager.anomaly')->distinct()->orderBy('user_id')->pluck('user_id')->all();

    // An order decided (accepted or lost) at a given time.
    $this->decided = function (Branch $branch, CarbonImmutable $at, bool $lost, string $status = 'rejected') {
        return $this->kit->order($branch, $lost
            ? ['status' => $status, 'created_at' => $at, 'accepted_at' => null, 'cancelled_at' => $at->addMinutes(2)]
            : ['status' => 'delivered', 'created_at' => $at, 'accepted_at' => $at->addMinute(), 'delivered_at' => $at->addMinutes(30)]);
    };

    $this->rate = function (Branch $branch, int $stars, CarbonImmutable $at) {
        $order = $this->kit->order($branch, ['created_at' => $at->subHour()]);

        return Rating::query()->create([
            'order_id' => $order->id, 'customer_id' => $order->customer_id, 'company_id' => $order->company_id,
            'branch_id' => $branch->id, 'food_stars' => $stars, 'created_at' => $at, 'updated_at' => $at,
        ]);
    };
});

/** 20 decided orders over the past 10 days, one lost (a 5 % baseline). */
function rejectionBaseline(object $t, Branch $branch): void
{
    foreach (range(1, 20) as $i) {
        ($t->decided)($branch, CarbonImmutable::now()->subHours(12 * $i), $i === 7);
    }
}

it('is scheduled every ten minutes', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'analytics:detect-anomalies'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/10 * * * *');
});

it('flags a branch whose rejection rate spikes above its baseline and alerts its managers', function () {
    rejectionBaseline($this, $this->kit->north);
    foreach (range(1, 10) as $i) {
        ($this->decided)($this->kit->north, CarbonImmutable::now()->subMinutes(10 * $i), $i <= 3, $i === 3 ? 'cancelled_by_customer' : 'rejected');
    }
    // A cancellation after acceptance is not "lost".
    $this->kit->order($this->kit->north, ['status' => 'cancelled_by_branch', 'created_at' => CarbonImmutable::now()->subMinutes(5), 'accepted_at' => CarbonImmutable::now()->subMinutes(4)]);

    expect(($this->sweep)())->toBe(1);

    $alert = ControlTowerAlert::query()->sole();
    expect($alert->kind)->toBe(AlertKind::RejectionSpike)
        ->and($alert->severity)->toBe(AlertSeverity::Critical)
        ->and($alert->branch_id)->toBe($this->kit->north->id)
        ->and($alert->meta['lost'])->toBe(3)
        ->and($alert->meta['decided'])->toBe(11)
        ->and($alert->meta['baseline_percent'])->toEqual(5)
        ->and($alert->title)->toContain('is losing orders')
        ->and(($this->notified)())->toBe([$this->branchManager->id]);
});

it('ignores a rejection rate below the threshold or on too few orders', function () {
    rejectionBaseline($this, $this->kit->north);
    // 1 lost of 10: 10 %, under the 20 % floor.
    foreach (range(1, 10) as $i) {
        ($this->decided)($this->kit->north, CarbonImmutable::now()->subMinutes(10 * $i), $i === 1);
    }
    // 4 lost of 5 at the other branch: too few orders.
    foreach (range(1, 5) as $i) {
        ($this->decided)($this->kit->south, CarbonImmutable::now()->subMinutes(10 * $i), $i <= 4);
    }

    expect(($this->sweep)())->toBe(0)
        ->and(ControlTowerAlert::query()->count())->toBe(0);

    // With a lower minimum the small branch counts.
    $this->kit->setting('analytics.rejection_min_orders', 5);
    expect(($this->sweep)())->toBe(1)
        ->and(ControlTowerAlert::query()->sole()->branch_id)->toBe($this->kit->south->id);
});

it('fires at most once per branch within the cooldown, and never when switched off', function () {
    foreach (range(1, 10) as $i) {
        ($this->decided)($this->kit->north, CarbonImmutable::now()->subMinutes(5 * $i), $i <= 5);
    }

    expect(($this->sweep)())->toBe(1);
    $this->travel(30)->minutes();
    expect(($this->sweep)())->toBe(0);

    $this->kit->setting('analytics.anomaly_cooldown_minutes', 20);
    expect(($this->sweep)())->toBe(1)
        ->and(ControlTowerAlert::query()->count())->toBe(2);

    $this->travel(30)->minutes();
    $this->kit->setting('analytics.anomaly_alerts', false);
    expect(($this->sweep)())->toBe(0);
});

it('flags a rating drop and alerts the brand managers and HQ', function () {
    foreach (range(1, 10) as $i) {
        ($this->rate)($this->kit->north, 5, CarbonImmutable::now()->subDays(8 + $i));
    }
    foreach ([3, 4, 3, 4, 3, 4, 3, 4] as $i => $stars) {
        ($this->rate)($this->kit->north, $stars, CarbonImmutable::now()->subHours(6 * ($i + 1)));
    }

    expect(($this->sweep)())->toBe(1);

    $alert = ControlTowerAlert::query()->sole();
    expect($alert->kind)->toBe(AlertKind::RatingDrop)
        ->and($alert->severity)->toBe(AlertSeverity::Critical)
        ->and($alert->meta['recent_avg'])->toEqual(3.5)
        ->and($alert->meta['baseline_avg'])->toEqual(5)
        ->and($alert->title)->toBe($this->kit->north->name_en.' rating dropped to 3.5★')
        ->and(($this->notified)())->toBe([$this->brandManager->id, $this->hq->id]);

    // Cooldown.
    $this->travel(15)->minutes();
    expect(($this->sweep)())->toBe(0);
});

it('ignores a small rating dip or too few ratings', function () {
    foreach (range(1, 10) as $i) {
        ($this->rate)($this->kit->north, 5, CarbonImmutable::now()->subDays(8 + $i));
        ($this->rate)($this->kit->south, 5, CarbonImmutable::now()->subDays(8 + $i));
    }
    // North: 4.75 on 8 ratings (a 0.25 dip).
    foreach ([5, 5, 5, 4, 5, 5, 5, 4] as $i => $stars) {
        ($this->rate)($this->kit->north, $stars, CarbonImmutable::now()->subHours(6 * ($i + 1)));
    }
    // South: a big drop, but only 4 ratings.
    foreach ([1, 2, 1, 2] as $i => $stars) {
        ($this->rate)($this->kit->south, $stars, CarbonImmutable::now()->subHours(6 * ($i + 1)));
    }

    expect(($this->sweep)())->toBe(0);
});

it('flags a driver’s repeated delays to HQ, not counting kitchen delays', function () {
    $driver = $this->kit->driver();
    $driver->user->forceFill(['name' => 'Fahad'])->save();
    $late = function (bool $kitchenLate = false) use ($driver) {
        $promised = CarbonImmutable::now()->subHours(2);
        $this->kit->order($this->kit->north, [
            'driver_id' => $driver->user_id, 'promised_at' => $promised, 'delivered_at' => $promised->addMinutes(25),
            'ready_at' => $promised->subMinutes(20), 'ready_actual_at' => $promised->subMinutes($kitchenLate ? -15 : 20),
        ]);
    };

    $late();
    $late();
    $late(kitchenLate: true);
    // On time.
    $this->kit->order($this->kit->north, ['driver_id' => $driver->user_id, 'promised_at' => CarbonImmutable::now()->subHour(), 'delivered_at' => CarbonImmutable::now()->subHour()->subMinutes(5)]);

    expect(($this->sweep)())->toBe(0);

    // A slow pickup makes three.
    Trip::query()->create([
        'company_id' => $this->kit->company->id, 'branch_id' => $this->kit->north->id, 'driver_id' => $driver->id,
        'status' => TripStatus::Completed, 'dispatch_at' => CarbonImmutable::now()->subHours(3), 'search_radius_km' => 3,
        'assigned_at' => CarbonImmutable::now()->subHours(3), 'arrived_branch_at' => CarbonImmutable::now()->subHours(3)->addMinutes(22),
    ]);

    expect(($this->sweep)())->toBe(1);

    $alert = ControlTowerAlert::query()->sole();
    expect($alert->kind)->toBe(AlertKind::DriverDelays)
        ->and($alert->driver_id)->toBe($driver->id)
        ->and($alert->branch_id)->toBeNull()
        ->and($alert->subject_key)->toBe('driver:'.$driver->id)
        ->and($alert->meta)->toMatchArray(['late_deliveries' => 2, 'slow_pickups' => 1])
        ->and($alert->title)->toBe('Fahad keeps running late')
        ->and(($this->notified)())->toBe([$this->hq->id]);

    $this->travel(10)->minutes();
    expect(($this->sweep)())->toBe(0);
});

it('counts a driver still on the way to the branch long after accepting as a slow pickup', function () {
    $driver = $this->kit->driver();
    foreach (range(1, 3) as $i) {
        Trip::query()->create([
            'company_id' => $this->kit->company->id, 'branch_id' => $this->kit->north->id, 'driver_id' => $driver->id,
            'status' => $i === 3 ? TripStatus::Assigned : TripStatus::Completed, 'dispatch_at' => CarbonImmutable::now()->subHours($i),
            'search_radius_km' => 3, 'assigned_at' => CarbonImmutable::now()->subHours($i),
            'arrived_branch_at' => $i === 3 ? null : CarbonImmutable::now()->subHours($i)->addMinutes(30),
        ]);
    }
    expect(($this->sweep)())->toBe(1)
        ->and(ControlTowerAlert::query()->sole()->meta['slow_pickups'])->toBe(3);
});

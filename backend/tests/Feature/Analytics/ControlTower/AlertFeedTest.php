<?php

use App\Domain\Analytics\ControlTower\AlertFeed;
use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Analytics\ControlTower\Models\ControlTowerAlert;
use App\Domain\Branches\Events\BranchStatusChanged;
use App\Domain\Notifications\Managers\ManagerAlerts;
use App\Domain\Notifications\Managers\SlaMonitor;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\OverloadGuard;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Notifications\Fakes\FakeWhatsApp;
use Tests\Feature\Notifications\Fakes\RecordingPush;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
    $this->kit = OrderKit::build();
    RecordingPush::install($this->app);
    FakeWhatsApp::install($this->app);
    Mail::fake();
    $this->manager = $this->kit->manager($this->kit->north);
});

it('records an order that reached the manager level of the acceptance escalation, once', function () {
    $order = $this->kit->order($this->kit->north, ['status' => 'pending_acceptance', 'pending_since' => CarbonImmutable::now()->subMinutes(3)]);

    app(OrderStateMachine::class)->escalate($order, OrderAcceptanceEscalated::REALARM, 60);
    expect(ControlTowerAlert::query()->count())->toBe(0);

    app(OrderStateMachine::class)->escalate($order, OrderAcceptanceEscalated::MANAGER, 185);
    event(new OrderAcceptanceEscalated($order->refresh(), OrderAcceptanceEscalated::MANAGER, 240));

    $alert = ControlTowerAlert::query()->sole();
    expect($alert->kind)->toBe(AlertKind::Unaccepted)
        ->and($alert->severity)->toBe(AlertSeverity::Critical)
        ->and([$alert->company_id, $alert->brand_id, $alert->branch_id, $alert->order_id])
        ->toBe([$this->kit->company->id, $this->kit->brand->id, $this->kit->north->id, $order->id])
        ->and($alert->subject_key)->toBe('order:'.$order->id)
        ->and($alert->title)->toBe("Order #{$order->code} still not accepted")
        ->and($alert->body)->toContain('3 min')
        ->and($alert->acknowledged_at)->toBeNull();
});

it('records SLA breaches from the SLA monitor', function () {
    $order = $this->kit->order($this->kit->north, [
        'status' => 'preparing', 'accepted_at' => CarbonImmutable::now()->subMinutes(30), 'ready_at' => CarbonImmutable::now()->subMinutes(14),
    ]);

    app(SlaMonitor::class)->sweep();
    app(SlaMonitor::class)->sweep();

    $alert = ControlTowerAlert::query()->sole();
    expect($alert->kind)->toBe(AlertKind::SlaBreach)
        ->and($alert->severity)->toBe(AlertSeverity::Warning)
        ->and($alert->order_id)->toBe($order->id)
        ->and($alert->meta['replace']['minutes'])->toBe('14')
        ->and($alert->meta['managers_reached'])->toBe(1);
});

it('records low ratings, critical at two stars or fewer', function () {
    $bad = $this->kit->order($this->kit->north);
    $meh = $this->kit->order($this->kit->south);

    app(ManagerAlerts::class)->lowRating($bad, 1, 'Cold fries');
    app(ManagerAlerts::class)->lowRating($meh, 3, null);

    $alerts = ControlTowerAlert::query()->orderBy('id')->get();
    expect($alerts)->toHaveCount(2)
        ->and($alerts[0]->kind)->toBe(AlertKind::LowRating)
        ->and($alerts[0]->severity)->toBe(AlertSeverity::Critical)
        ->and($alerts[0]->title)->toBe("Order #{$bad->code} rated 1★")
        ->and($alerts[0]->body)->toContain('Cold fries')
        ->and($alerts[1]->severity)->toBe(AlertSeverity::Warning)
        ->and($alerts[1]->branch_id)->toBe($this->kit->south->id);
});

it('records overload auto-pauses only, once per pause', function () {
    $branch = $this->kit->north;
    $branch->forceFill(['max_parallel_orders' => 2])->save();
    foreach (range(1, 3) as $i) {
        $this->kit->order($branch, ['status' => 'pending_acceptance']);
    }

    app(OverloadGuard::class)->evaluate($branch->refresh());
    event(new BranchStatusChanged($branch->refresh(), 'overloaded', 3));
    event(new BranchStatusChanged($branch, 'manual', 3));
    event(new BranchStatusChanged($this->kit->south, 'busy', 2));

    $alert = ControlTowerAlert::query()->sole();
    expect($alert->kind)->toBe(AlertKind::BranchPaused)
        ->and($alert->branch_id)->toBe($branch->id)
        ->and($alert->subject_key)->toBe('branch:'.$branch->id)
        ->and($alert->body)->toContain('3 orders (capacity 2)')
        ->and($alert->body)->toContain('10 min');

    // After the pause window a new pause is a new item.
    $this->travel(11)->minutes();
    event(new BranchStatusChanged($branch->forceFill(['paused_until' => CarbonImmutable::now()->addMinutes(10)]), 'overloaded', 4));
    expect(ControlTowerAlert::query()->count())->toBe(2);
});

it('acknowledges an alert once and renders it in the viewer’s language', function () {
    $this->kit->north->forceFill(['name_en' => 'North', 'name_ar' => 'الشمال'])->save();
    $order = $this->kit->order($this->kit->north);
    app(ManagerAlerts::class)->slaBreach($order, 12);
    $alert = ControlTowerAlert::query()->sole();

    expect($alert->localizedTitle('ar'))->toBe("الطلب #{$order->code} متأخر في المطبخ")
        ->and($alert->localizedBody('ar'))->toContain('الشمال')
        ->and($alert->localizedBody('en'))->toContain('North');

    $feed = app(AlertFeed::class);
    expect($feed->acknowledge($alert, $this->manager))->toBeTrue()
        ->and($alert->acknowledged_by)->toBe($this->manager->id)
        ->and($alert->acknowledged_at?->equalTo(CarbonImmutable::now()))->toBeTrue()
        ->and($feed->acknowledge($alert, $this->kit->manager($this->kit->south)))->toBeFalse()
        ->and($alert->refresh()->acknowledged_by)->toBe($this->manager->id);
});

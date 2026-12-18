<?php

use App\Domain\Analytics\ControlTower\ControlTowerAccess;
use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Analytics\ControlTower\Models\ControlTowerAlert;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Ops\Heartbeat;
use App\Domain\Ops\OpsAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Ops\OpsKit;
use Tests\Support\World;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'));
    $this->world = World::build();
    config(['platform.defaults.ops.failed_jobs_alert_threshold' => 3, 'platform.defaults.ops.failed_jobs_window_minutes' => 15]);
});

it('runs ops:watch every minute on every scheduler host', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'ops:watch'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->onOneServer)->toBeFalse();
});

it('stamps the scheduler heartbeat', function () {
    expect(app(Heartbeat::class)->last())->toBeNull();

    $this->artisan('ops:watch')->assertSuccessful();

    expect(app(Heartbeat::class)->last()?->equalTo(CarbonImmutable::now()))->toBeTrue()
        ->and(app(Heartbeat::class)->isStale())->toBeFalse();
});

it('alerts every company HQ when jobs keep failing, then keeps quiet for the cooldown', function () {
    OpsKit::failJob(CarbonImmutable::now()->subMinutes(20));
    OpsKit::failJob(CarbonImmutable::now()->subMinutes(3));
    OpsKit::failJob(CarbonImmutable::now()->subMinutes(2));

    $this->artisan('ops:watch')->assertSuccessful();
    expect(ControlTowerAlert::query()->count())->toBe(0);

    OpsKit::failJob();
    $this->artisan('ops:watch')->expectsOutputToContain('Alerted HQ of 2 company(ies)')->assertSuccessful();

    $alert = ControlTowerAlert::query()->where('company_id', $this->world->company->id)->sole();
    expect($alert->kind)->toBe(AlertKind::QueueFailures)
        ->and($alert->severity)->toBe(AlertSeverity::Critical)
        ->and($alert->title)->toBe('3 background jobs failed in 15 min')
        ->and($alert->localizedTitle('ar'))->toBe('فشلت 3 مهمة خلفية خلال 15 د')
        ->and(NotificationLog::query()->where('user_id', $this->world->hq->id)->where('event', 'manager.anomaly')->exists())->toBeTrue()
        ->and(NotificationLog::query()->where('user_id', $this->world->brandManager->id)->exists())->toBeFalse();

    // Still failing a minute later: no second alert inside the cooldown…
    OpsKit::failJob();
    $this->travel(1)->minute();
    $this->artisan('ops:watch')->assertSuccessful();
    expect(ControlTowerAlert::query()->count())->toBe(2);

    // …not even when the cache gate was lost (the feed remembers).
    Cache::forget('ops:alert:queue_failures');
    expect(app(OpsAlerts::class)->checkFailedJobs())->toBe(0);

    // After the cooldown it fires again if jobs are still failing.
    $this->travel(61)->minutes();
    foreach (range(1, 3) as $_) {
        OpsKit::failJob();
    }
    expect(app(OpsAlerts::class)->checkFailedJobs())->toBe(2);
});

it('shows ops alerts to HQ only, not to brand or branch managers', function () {
    foreach (range(1, 3) as $_) {
        OpsKit::failJob();
    }
    app(OpsAlerts::class)->checkFailedJobs();

    $access = app(ControlTowerAccess::class);
    expect($access->alerts($this->world->hq)->count())->toBe(1)
        ->and($access->alerts($this->world->brandManager)->count())->toBe(0)
        ->and($access->alerts($this->world->branchManager)->count())->toBe(0);
});

it('reports a stale scheduler, but a scheduler that never ran only in production', function () {
    expect(app(OpsAlerts::class)->checkScheduler())->toBe(0);

    app()->detectEnvironment(fn () => 'production');
    expect(app(OpsAlerts::class)->checkScheduler())->toBe(2);
    app()->detectEnvironment(fn () => 'testing');
});

it('does not report a scheduler that beat recently', function () {
    app(Heartbeat::class)->beat(CarbonImmutable::now()->subMinutes(4));

    expect(app(OpsAlerts::class)->checkScheduler())->toBe(0);

    $this->travel(1)->minute();
    expect(app(OpsAlerts::class)->checkScheduler())->toBe(2);
});

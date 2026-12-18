<?php

use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Models\ControlTowerAlert;
use App\Domain\Ops\Heartbeat;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Ops\OpsKit;
use Tests\Support\World;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'));
    app(Heartbeat::class)->beat();
});

it('reports every ops check as ok on a healthy server', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('ops.status', 'ok')
        ->assertJsonPath('ops.queue.status', 'ok')
        ->assertJsonPath('ops.scheduler.status', 'ok')
        ->assertJsonPath('ops.scheduler.last_run_minutes_ago', 0)
        ->assertJsonPath('ops.failed_jobs.last_hour', 0);

    $this->getJson('/api/v1/health?strict=1')->assertOk();
});

it('stays 200 for the apps when only ops are degraded, and 503 for strict monitors', function () {
    $this->travel(6)->minutes();

    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('ops.status', 'degraded')
        ->assertJsonPath('ops.scheduler.status', 'stale')
        ->assertJsonPath('ops.scheduler.last_run_minutes_ago', 6);

    $this->getJson('/api/v1/health?strict=1')
        ->assertStatus(503)
        ->assertJsonPath('ops.status', 'degraded');
});

it('counts the jobs that failed in the last hour', function () {
    config(['platform.defaults.ops.failed_jobs_alert_threshold' => 3]);
    OpsKit::failJob(CarbonImmutable::now()->subMinutes(90));
    OpsKit::failJob(CarbonImmutable::now()->subMinutes(10));
    OpsKit::failJob(CarbonImmutable::now()->subMinutes(5));

    $this->getJson('/api/v1/health')
        ->assertJsonPath('ops.failed_jobs.last_hour', 2)
        ->assertJsonPath('ops.failed_jobs.status', 'ok');

    OpsKit::failJob();
    $this->getJson('/api/v1/health')
        ->assertJsonPath('ops.failed_jobs.last_hour', 3)
        ->assertJsonPath('ops.failed_jobs.status', 'failing')
        ->assertJsonPath('ops.status', 'degraded');
});

it('reports the age of the oldest waiting job on a database queue', function () {
    config(['queue.default' => 'database']);
    DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
        'available_at' => CarbonImmutable::now()->subMinutes(8)->getTimestamp(),
        'created_at' => CarbonImmutable::now()->subMinutes(8)->getTimestamp(),
    ]);

    $this->getJson('/api/v1/health')
        ->assertJsonPath('ops.queue.status', 'backlog')
        ->assertJsonPath('ops.queue.oldest_pending_seconds', 480);
});

it('answers 503 "down" when the cache fails, without leaking the error', function () {
    config(['cache.default' => 'redis', 'cache.stores.redis.connection' => 'cache', 'database.redis.cache.port' => 1, 'database.redis.cache.host' => '127.0.0.1', 'database.redis.cache.url' => null]);
    app('redis')->purge('cache');

    $response = $this->getJson('/api/v1/health')
        ->assertStatus(503)
        ->assertJsonPath('status', 'down')
        ->assertJsonPath('checks.cache', 'fail');

    expect($response->getContent())->not->toContain('127.0.0.1')
        ->not->toContain('refused')
        ->not->toContain((string) config('app.key'));
});

it('tells HQ about a stopped scheduler after answering, once per cooldown', function () {
    $world = World::build();
    $this->travel(7)->minutes();

    $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('ops.scheduler.status', 'stale');
    $this->getJson('/api/v1/health')->assertOk();

    $alerts = ControlTowerAlert::query()->where('kind', AlertKind::SchedulerStale->value)->get();
    expect($alerts)->toHaveCount(2)
        ->and($alerts->pluck('company_id')->sort()->values()->all())->toBe([$world->company->id, $world->otherCompany->id])
        ->and($alerts->first()->branch_id)->toBeNull()
        ->and($alerts->first()->title)->toBe('The scheduler has not run for 7 min');
});

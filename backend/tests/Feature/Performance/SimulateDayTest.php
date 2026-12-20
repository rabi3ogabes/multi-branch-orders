<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Models\Order;
use App\Domain\Simulation\DaySimulation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

uses(RefreshDatabase::class);

const DAY_CHECKS = [
    'Auto-accept', 'Auto-dispatch', 'Acceptance escalation', 'Unaccepted reroute or apology',
    'Busy mode under load', 'Driver reassignment', 'Late-order SLA alerts', 'Control tower alerts',
    'Anomaly detection run', 'Marketing triggers', 'Loyalty points on delivery',
    'Rejections and cancellations', 'Ratings and low-rating alert', 'Every order finished',
];

it('simulates a day on which every automation fires, then rolls it all back', function () {
    $this->seed(DatabaseSeeder::class);
    $orders = Order::query()->withoutGlobalScopes()->count();
    $users = User::query()->count();

    $code = Artisan::call('simulate:day', ['--orders' => 12, '--seed' => 7]);
    $output = Artisan::output();

    expect($code)->toBe(0, $output)
        ->and($output)->not->toContain('FAIL')
        ->and($output)->toContain('Every automation fired.')
        ->and($output)->toContain('Accepted without a human tap')
        ->and($output)->toContain('Placed → accepted, p50')
        ->and($output)->toContain('On time (vs promised)');
    foreach (DAY_CHECKS as $label) {
        expect($output)->toMatch('/PASS\s+'.preg_quote($label, '/').'/u');
    }

    // The loyalty line counts orders, not ledger rows: a badge or referral
    // bonus on the same order must not make it more than the deliveries.
    preg_match('/(\d+) delivered order\(s\) earned points/', $output, $earned);
    preg_match('/Delivered \/ cancelled\s*\|\s*(\d+) \//u', $output, $delivered);
    expect((int) ($earned[1] ?? -1))->toBeGreaterThan(0)
        ->toBeLessThanOrEqual((int) ($delivered[1] ?? 0));

    // Dry run (the default): nothing it did survives, the clock is real again.
    expect(Order::query()->withoutGlobalScopes()->count())->toBe($orders)
        ->and(User::query()->count())->toBe($users)
        ->and(Date::hasTestNow())->toBeFalse();
});

it('keeps the simulated day with --keep and restores the short-staffed kitchen', function () {
    $this->seed(DatabaseSeeder::class);
    $capacities = Branch::withoutGlobalScopes()->orderBy('id')->pluck('max_parallel_orders', 'id')->all();

    $code = Artisan::call('simulate:day', ['--orders' => 10, '--seed' => 42, '--keep' => true]);

    expect($code)->toBe(0, Artisan::output())
        ->and(Order::query()->withoutGlobalScopes()->where('idempotency_key', 'like', 'sim-day-%')->count())->toBe(10)
        ->and(Branch::withoutGlobalScopes()->orderBy('id')->pluck('max_parallel_orders', 'id')->all())->toBe($capacities);
});

it('never runs in production', function () {
    $this->app->detectEnvironment(fn () => 'production');

    $this->artisan('simulate:day')
        ->expectsOutputToContain('never runs in production')
        ->assertFailed();
});

it('takes either --dry-run or --keep', function () {
    $this->artisan('simulate:day', ['--dry-run' => true, '--keep' => true])
        ->expectsOutputToContain('Choose --dry-run or --keep')
        ->assertFailed();
});

it('reports nearest-rank percentiles', function () {
    expect(DaySimulation::percentile([], 50))->toBeNull()
        ->and(DaySimulation::percentile([4], 95))->toBe(4)
        ->and(DaySimulation::percentile([1, 2, 3, 4, 5, 6, 7, 8, 9, 10], 50))->toBe(5)
        ->and(DaySimulation::percentile([1, 2, 3, 4, 5, 6, 7, 8, 9, 10], 95))->toBe(10);
});

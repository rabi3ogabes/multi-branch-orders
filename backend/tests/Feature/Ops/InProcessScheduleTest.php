<?php

use App\Domain\Shared\Scheduling\InProcess;
use App\Domain\Shared\Settings\Setting;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingsService;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

function scheduledTask(string $name): ?Event
{
    return collect(app(Schedule::class)->events())->first(fn (Event $event) => $event->description === $name);
}

it('checks drivers and unaccepted orders every 10 seconds without starting a PHP process', function (string $name) {
    $event = scheduledTask($name);

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->repeatSeconds)->toBe(10)
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(5) // a killed run must not stop dispatch for a day
        ->and($event->onOneServer)->toBeTrue();
})->with(['orders:watch-acceptance', 'dispatch:tick']);

it('runs those two checks before everything else in the minute', function () {
    $order = collect(app(Schedule::class)->events())->map(fn (Event $event) => $event->description)->take(2);

    expect($order->all())->toBe(['orders:watch-acceptance', 'dispatch:tick']);
});

it('starts no extra PHP process for anything that runs every minute', function () {
    $processes = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event) => $event->expression === '* * * * *' && ! $event instanceof CallbackEvent)
        ->map(fn (Event $event) => $event->command);

    expect($processes->all())->toBe([]);
});

it('really dispatches a driver when the scheduler runs', function () {
    $kit = OrderKit::build();
    $kit->driver();
    $order = $kit->deliveryOrder($kit->north);
    expect($order->refresh()->trip_id)->toBeNull();

    scheduledTask('dispatch:tick')->run(app());

    expect($order->refresh()->trip_id)->not->toBeNull();
});

it('follows a setting changed between two runs of the same process', function () {
    $seen = [];
    Artisan::command('test:read-setting', function (SettingsService $settings) use (&$seen) {
        $settings->get('order.acceptance_timeout_seconds'); // the second read is remembered
        $seen[] = $settings->get('order.acceptance_timeout_seconds');
    });
    $event = InProcess::command(app(Schedule::class), 'test:read-setting');

    app(SettingsService::class)->set('order.acceptance_timeout_seconds', 60, SettingLevel::Global);
    $event->run(app());

    // Changed by another process: this one only sees the database and the shared cache.
    Setting::query()->where('key', 'order.acceptance_timeout_seconds')->update(['value' => json_encode(25)]);
    Cache::flush();
    $event->run(app());

    expect($seen)->toBe([60, 25]);
});

it('reports a failing command and frees it for the next run', function () {
    $fail = true;
    $runs = 0;
    Artisan::command('test:flaky', function () use (&$fail, &$runs) {
        $runs++;

        return $fail ? 1 : 0;
    });
    $event = InProcess::command(app(Schedule::class), 'test:flaky')->withoutOverlapping(5);

    expect(fn () => $event->run(app()))->toThrow(RuntimeException::class, 'test:flaky failed with exit code 1.');

    $fail = false;
    $event->run(app());

    expect($runs)->toBe(2)->and($event->exitCode)->toBe(0);
});

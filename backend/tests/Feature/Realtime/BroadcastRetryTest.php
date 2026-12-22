<?php

use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Shared\Queue\BroadcastRetry;
use App\Domain\Tracking\Events\TrackingDriverMoved;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Broadcasting\Factory as BroadcastingFactory;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\File;

/** @return list<class-string<ShouldBroadcast>> every live update the app queues */
function queuedLiveUpdates(): array
{
    return collect(File::allFiles(app_path()))
        ->filter(fn (SplFileInfo $file) => str_contains(File::get($file->getPathname()), 'implements ShouldBroadcast'))
        ->map(fn (SplFileInfo $file) => 'App\\'.str_replace(['/', '.php'], ['\\', ''], strtr(
            substr($file->getPathname(), strlen(app_path()) + 1),
            DIRECTORY_SEPARATOR,
            '/',
        )))
        ->filter(fn (string $class) => class_exists($class) && is_subclass_of($class, ShouldBroadcast::class))
        ->values()
        ->all();
}

it('finds every live update', function () {
    expect(queuedLiveUpdates())
        ->toContain(OrderStatusChanged::class, TrackingDriverMoved::class)
        ->and(count(queuedLiveUpdates()))->toBeGreaterThanOrEqual(13);
});

it('retries every live update long enough to ride out a websocket restart', function () {
    // A deploy restarts Reverb for about 20 s; the tries must still be going after that.
    expect(array_sum(BroadcastRetry::BACKOFF))->toBeGreaterThanOrEqual(45)
        ->and(count(BroadcastRetry::BACKOFF))->toBe(BroadcastRetry::TRIES - 1);

    foreach (array_diff(queuedLiveUpdates(), [TrackingDriverMoved::class]) as $class) {
        $job = new BroadcastEvent((new ReflectionClass($class))->newInstanceWithoutConstructor());

        expect($job->tries)->toBe(BroadcastRetry::TRIES, $class)
            ->and($job->backoff)->toBe(BroadcastRetry::BACKOFF, $class);
    }
});

it('retries a driver position only while it is fresh, so it never ends in failed jobs', function () {
    $job = new BroadcastEvent(new TrackingDriverMoved('tok', 25.3, 51.5, '2026-12-22T14:37:18Z'));

    expect($job->tries)->toBe(BroadcastRetry::TRIES)
        ->and($job->backoff)->toHaveCount($job->tries - 1)
        // The last try always comes after the position went stale, and then sends nothing.
        ->and(array_sum($job->backoff))->toBeGreaterThan(TrackingDriverMoved::FRESH_SECONDS);
});

it('sends a fresh driver position and drops a stale one', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 14:37:19', 'UTC'));
    // The queue stores the event serialized; the freshness has to survive that.
    $event = unserialize(serialize(new TrackingDriverMoved('tok', 25.3, 51.5, '2026-12-22T14:37:18Z')));

    expect($event->broadcastOn())->toHaveCount(1);

    $this->travel(TrackingDriverMoved::FRESH_SECONDS)->seconds();
    expect($event->broadcastOn())->toHaveCount(1);

    $this->travel(1)->seconds();
    expect($event->broadcastOn())->toBe([]);
});

it('drops a stale position instead of failing while the websocket server is down', function () {
    config(['broadcasting.connections.down' => ['driver' => 'down'], 'broadcasting.default' => 'down']);
    Broadcast::extend('down', fn () => new class extends Broadcaster
    {
        public function auth($request): mixed
        {
            return null;
        }

        public function validAuthenticationResponse($request, $result): mixed
        {
            return null;
        }

        public function broadcast(array $channels, $event, array $payload = []): void
        {
            throw new BroadcastException('Pusher error: cURL error 7: Failed to connect to 127.0.0.1 port 8090');
        }
    });
    $job = new BroadcastEvent(new TrackingDriverMoved('tok', 25.3, 51.5, '2026-12-22T14:37:18Z'));

    // Fresh: the failure is real and the queue retries it.
    expect(fn () => $job->handle(app(BroadcastingFactory::class)))->toThrow(BroadcastException::class);

    // Stale by the last try: nothing to send, so the job ends cleanly instead of failing.
    $this->travel(TrackingDriverMoved::FRESH_SECONDS + 1)->seconds();
    $job->handle(app(BroadcastingFactory::class));
})->throwsNoExceptions();

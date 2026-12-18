<?php

use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Listeners\AlertManagersOfUnacceptedOrder;
use App\Domain\Notifications\Managers\ManagerAlerts;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Router\NotificationRouter;
use App\Domain\Notifications\Router\Recipient;
use App\Domain\Ops\Release;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;
use App\Domain\Shared\Queue\DeliveryGuard;
use App\Domain\Shared\Queue\ReliableQueueWork;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Finder\Finder;
use Tests\Feature\Notifications\Fakes\RecordingPush;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

/** @return list<class-string> every queued job and listener class under app/ */
function queuedClasses(): array
{
    $classes = [];
    foreach ((new Finder)->files()->in(app_path())->name('*.php') as $file) {
        $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
        if (class_exists($class) && is_subclass_of($class, ShouldQueue::class) && ! (new ReflectionClass($class))->isAbstract()) {
            $classes[] = $class;
        }
    }
    sort($classes);

    return $classes;
}

function fakeQueueJob(string $uuid): Job
{
    $job = Mockery::mock(Job::class);
    $job->shouldReceive('uuid')->andReturn($uuid);

    return $job;
}

it('gives every queued job and listener retries, a backoff and failure handling', function () {
    $classes = queuedClasses();
    expect($classes)->not->toBeEmpty();

    foreach ($classes as $class) {
        $reflection = new ReflectionClass($class);
        $defaults = $reflection->getDefaultProperties();

        expect($defaults['tries'] ?? null)->toBeInt("{$class} needs \$tries")
            ->and($defaults['tries'])->toBeGreaterThan(1)
            ->and(isset($defaults['backoff']) || $reflection->hasMethod('backoff'))->toBeTrue("{$class} needs a backoff")
            ->and($reflection->hasMethod('failed'))->toBeTrue("{$class} needs failed()")
            ->and(in_array(ReliableQueueWork::class, class_uses_recursive($class), true))->toBeTrue("{$class} should use ReliableQueueWork");
    }
});

it('logs a job that failed for good', function () {
    Log::spy();
    $listener = app(AlertManagersOfUnacceptedOrder::class);
    $listener->setJob(fakeQueueJob('job-uuid-1'));

    $listener->failed(new stdClass, new RuntimeException('FCM down'));

    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context) => str_contains($message, 'AlertManagersOfUnacceptedOrder')
        && $context['uuid'] === 'job-uuid-1' && $context['error'] === 'FCM down' && $context['exception'] === RuntimeException::class);
});

describe('idempotent sends', function () {
    beforeEach(function () {
        CarbonImmutable::setTestNow('2026-12-20 12:00:00');
        Mail::fake();
        $this->kit = OrderKit::build();
        $this->push = RecordingPush::install($this->app);
        $this->managers = [$this->kit->manager($this->kit->north), $this->kit->manager($this->kit->north)];
        foreach ($this->managers as $i => $manager) {
            Device::query()->create(['user_id' => $manager->id, 'fcm_token' => "manager-{$i}", 'platform' => 'android', 'app' => 'restaurant', 'locale' => 'en']);
        }
        $this->order = $this->kit->order($this->kit->north, ['status' => 'pending_acceptance']);
    });

    afterEach(fn () => CarbonImmutable::setTestNow());

    it('does not alert the managers twice when the same queued job runs again', function () {
        $event = new OrderAcceptanceEscalated($this->order, OrderAcceptanceEscalated::MANAGER, 130);

        foreach ([1, 2] as $_) {
            $listener = app(AlertManagersOfUnacceptedOrder::class);
            $listener->setJob(fakeQueueJob('retry-me'));
            $listener->handle($event);
        }

        expect($this->push->ofType('manager.alert'))->toHaveCount(2)
            ->and(NotificationLog::query()->where('event', 'manager.unaccepted')->where('channel', 'push')->count())->toBe(2);

        // A new event is a new job: it is sent again.
        $listener = app(AlertManagersOfUnacceptedOrder::class);
        $listener->setJob(fakeQueueJob('another-job'));
        $listener->handle($event);
        expect($this->push->ofType('manager.alert'))->toHaveCount(4);
    });

    it('resumes a job that failed halfway, reaching only the people it missed', function () {
        $guard = app(DeliveryGuard::class);
        $router = app(NotificationRouter::class);
        $notification = app(ManagerAlerts::class)->notification($this->order, $this->kit->north, ManagerAlerts::UNACCEPTED, 2);

        // First try: the first manager is reached, then the job dies.
        $guard->within('job:half', fn () => $router->route($notification, Recipient::staff($this->managers[0])));

        // The retry walks the whole list again.
        $results = $guard->within('job:half', fn () => array_map(
            fn (User $manager) => $router->route($notification, Recipient::staff($manager)),
            $this->managers,
        ));

        expect(array_map(fn (array $push) => $push['tokens'], $this->push->ofType('manager.alert')))->toBe([['manager-0'], ['manager-1']])
            ->and($results[0]->reached())->toBeTrue()
            ->and($results[0]->logs)->toBe([])
            ->and($results[1]->reached())->toBeTrue();
    });

    it('does not guard code that runs outside a queued job', function () {
        $notification = app(ManagerAlerts::class)->notification($this->order, $this->kit->north, ManagerAlerts::UNACCEPTED, 2);
        $router = app(NotificationRouter::class);

        $router->route($notification, Recipient::staff($this->managers[0]));
        $router->route($notification, Recipient::staff($this->managers[0]));

        expect($this->push->ofType('manager.alert'))->toHaveCount(2);
    });
});

it('names the Sentry release after the version and the deployed commit', function () {
    $dir = sys_get_temp_dir().'/release-'.uniqid();
    mkdir($dir.'/.git/refs/heads', 0777, true);
    file_put_contents($dir.'/.git/HEAD', "ref: refs/heads/main\n");
    file_put_contents($dir.'/.git/refs/heads/main', str_repeat('ab', 20)."\n");

    expect(Release::name(null, '1.4.0', $dir))->toBe('multi-branch-orders@1.4.0+abababa')
        ->and(Release::name('custom-2026', '1.4.0', $dir))->toBe('custom-2026')
        ->and(Release::name(null, '1.4.0', $dir.'/no-repo/backend'))->toBe('multi-branch-orders@1.4.0')
        ->and(Release::name(null, null, $dir.'/no-repo/backend'))->toBeNull()
        ->and(config('sentry.release'))->toStartWith('multi-branch-orders@'.config('platform.version'));

    // A packed ref (after git gc) is read too.
    unlink($dir.'/.git/refs/heads/main');
    file_put_contents($dir.'/.git/packed-refs', "# pack-refs\n".str_repeat('cd', 20)." refs/heads/main\n");
    expect(Release::gitSha($dir))->toBe('cdcdcdc');
});

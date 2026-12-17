<?php

use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Mail\NotificationMail;
use App\Domain\Notifications\Managers\DailySummary;
use App\Domain\Notifications\Managers\ManagerAlerts;
use App\Domain\Notifications\Managers\SlaMonitor;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Orders\OrderStateMachine;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Notifications\Fakes\FakeWhatsApp;
use Tests\Feature\Notifications\Fakes\RecordingPush;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-20 12:00:00');
    $this->kit = OrderKit::build();
    $this->push = RecordingPush::install($this->app);
    $this->wa = FakeWhatsApp::install($this->app);
    Mail::fake();

    $this->manager = $this->kit->manager($this->kit->north);
    $this->manager->forceFill(['locale' => 'en'])->save();
    $this->device = fn (User $user, string $token, string $locale = 'en') => Device::query()->create([
        'user_id' => $user->id, 'fcm_token' => $token, 'platform' => 'android', 'app' => 'restaurant', 'locale' => $locale,
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('alerts the branch manager’s phone when an order is still unaccepted (push contract)', function () {
    ($this->device)($this->manager, 'manager-phone');
    $order = $this->kit->order($this->kit->north, ['status' => 'pending_acceptance', 'pending_since' => CarbonImmutable::now()->subMinutes(2)]);

    app(OrderStateMachine::class)->escalate($order, 1, 60);
    expect($this->push->ofType('manager.alert'))->toBe([]);

    app(OrderStateMachine::class)->escalate($order, 2, 125);

    $alerts = $this->push->ofType('manager.alert');
    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['tokens'])->toBe(['manager-phone'])
        ->and($alerts[0]['message']->data)->toBe([
            'type' => 'manager.alert',
            'kind' => 'unaccepted',
            'order_id' => (string) $order->id,
            'order_code' => $order->code,
            'branch_id' => (string) $this->kit->north->id,
        ])
        ->and($alerts[0]['message']->notification?->title)->toBe("Order #{$order->code} is waiting to be accepted")
        ->and($alerts[0]['message']->notification?->body)->toContain('2 min');

    expect(NotificationLog::query()->where('event', 'manager.unaccepted')->where('channel', 'push')->sole()->user_id)->toBe($this->manager->id);
});

it('falls back to the brand managers when the branch has no manager of its own', function () {
    $brandManager = User::factory()->staff(Role::BrandManager, $this->kit->company->id)->create(['locale' => 'ar'])->refresh();
    $brandManager->managedBrands()->attach($this->kit->brand);
    ($this->device)($brandManager, 'brand-phone', 'ar');
    $order = $this->kit->order($this->kit->south, ['status' => 'pending_acceptance']);

    app(OrderStateMachine::class)->escalate($order, 2, 130);

    $alerts = $this->push->ofType('manager.alert');
    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['tokens'])->toBe(['brand-phone'])
        ->and($alerts[0]['message']->notification?->title)->toBe("الطلب #{$order->code} بانتظار القبول");
});

it('uses a paid utility template for a manager without the app only when allowed', function () {
    $this->wa->approve('manager_alert', params: 2);
    $order = $this->kit->order($this->kit->north, ['status' => 'pending_acceptance']);

    app(OrderStateMachine::class)->escalate($order, 2, 130);
    expect($this->wa->sent)->toBe([]);
    Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($this->manager->email));

    $this->kit->setting('notifications.paid_whatsapp_manager_alerts', true);
    app(ManagerAlerts::class)->unaccepted($order->refresh(), 190);

    expect($this->wa->sent)->toHaveCount(1)
        ->and($this->wa->sent[0]['name'])->toBe('manager_alert')
        ->and($this->wa->sent[0]['params'][0])->toBe("Order #{$order->code} is waiting to be accepted");
    $wa = NotificationLog::query()->where('event', 'manager.unaccepted')->where('channel', 'whatsapp')->where('status', 'sent')->sole();
    expect($wa->cost_minor)->toBe((int) config('whatsapp.rates.utility'))
        ->and($wa->category?->value)->toBe('utility');
});

it('alerts the managers once when an order runs past its ready time', function () {
    ($this->device)($this->manager, 'manager-phone');
    $late = $this->kit->order($this->kit->north, ['status' => 'preparing', 'accepted_at' => CarbonImmutable::now()->subMinutes(30), 'ready_at' => CarbonImmutable::now()->subMinutes(12)]);
    $withinGrace = $this->kit->order($this->kit->north, ['status' => 'accepted', 'accepted_at' => CarbonImmutable::now()->subMinutes(20), 'ready_at' => CarbonImmutable::now()->subMinutes(5)]);
    $this->kit->order($this->kit->north, ['status' => 'ready', 'ready_at' => CarbonImmutable::now()->subMinutes(30)]);

    $this->artisan('notifications:watch-sla')->assertSuccessful();

    $alerts = $this->push->ofType('manager.alert');
    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['message']->data['kind'])->toBe('sla_breach')
        ->and($alerts[0]['message']->data['order_code'])->toBe($late->code)
        ->and($alerts[0]['message']->notification?->body)->toContain('12 min');

    // Once per order.
    app(SlaMonitor::class)->sweep();
    expect($this->push->ofType('manager.alert'))->toHaveCount(1);

    // The other one breaches when its grace runs out.
    app(SlaMonitor::class)->sweep(CarbonImmutable::now()->addMinutes(6));
    expect(collect($this->push->ofType('manager.alert'))->pluck('message.data.order_code')->all())->toBe([$late->code, $withinGrace->code]);
});

it('keeps quiet about late orders when SLA alerts are off', function () {
    ($this->device)($this->manager, 'manager-phone');
    $this->kit->setting('notifications.sla_alerts', false);
    $this->kit->order($this->kit->north, ['status' => 'preparing', 'ready_at' => CarbonImmutable::now()->subMinutes(40)]);

    expect(app(SlaMonitor::class)->sweep())->toBe(0)
        ->and($this->push->sent)->toBe([]);
});

it('sends each branch its daily summary once, at its local time (push contract)', function () {
    ($this->device)($this->manager, 'manager-phone');
    $day = CarbonImmutable::parse('2026-12-20 10:00:00');
    $this->kit->order($this->kit->north, ['created_at' => $day, 'pending_since' => $day, 'accepted_at' => $day->addSeconds(40), 'actual_prep_min' => 12, 'total' => 5000]);
    $this->kit->order($this->kit->north, ['created_at' => $day->addHour(), 'pending_since' => $day->addHour(), 'accepted_at' => $day->addHour()->addSeconds(80), 'actual_prep_min' => 16, 'total' => 7000]);
    $this->kit->order($this->kit->north, ['created_at' => $day->addHours(2), 'status' => 'cancelled_by_branch', 'total' => 3000]);

    // Riyadh is UTC+3: 23:29 local is too early for the 23:30 default.
    CarbonImmutable::setTestNow('2026-12-20 20:29:00');
    expect(app(DailySummary::class)->sweep())->toBe(0);

    CarbonImmutable::setTestNow('2026-12-20 20:31:00');
    $this->artisan('notifications:daily-summaries')->assertSuccessful();

    $summaries = $this->push->ofType('manager.summary');
    expect($summaries)->toHaveCount(1)
        ->and($summaries[0]['message']->data)->toBe([
            'type' => 'manager.summary',
            'branch_id' => (string) $this->kit->north->id,
            'date' => '2026-12-20',
        ])
        ->and($summaries[0]['message']->notification?->body)->toBe('3 orders · SAR 120.00 · 1 cancelled');

    $figures = NotificationLog::query()->where('event', 'manager.summary')->where('channel', 'push')->sole()->meta['figures'];
    expect($figures)->toMatchArray([
        'orders' => 3, 'completed' => 2, 'revenue' => 12000, 'cancelled' => 1,
        'avg_accept_seconds' => 60, 'avg_prep_min' => 14,
    ]);

    // Once a day; the south branch has no manager, so nothing goes there.
    CarbonImmutable::setTestNow('2026-12-20 20:45:00');
    expect(app(DailySummary::class)->sweep())->toBe(0)
        ->and($this->push->ofType('manager.summary'))->toHaveCount(1);
});

it('sends a morning recap of yesterday when the summary time is before noon', function () {
    ($this->device)($this->manager, 'manager-phone');
    $this->kit->setting('notifications.daily_summary_time', '08:00');

    CarbonImmutable::setTestNow('2026-12-21 05:05:00'); // 08:05 in Riyadh
    app(DailySummary::class)->sweep();

    $summaries = $this->push->ofType('manager.summary');
    expect($summaries)->toHaveCount(1)
        ->and($summaries[0]['message']->data['date'])->toBe('2026-12-20');
});

it('skips the daily summary when it is switched off', function () {
    ($this->device)($this->manager, 'manager-phone');
    $this->kit->setting('notifications.daily_summary', false);

    CarbonImmutable::setTestNow('2026-12-20 20:45:00');

    expect(app(DailySummary::class)->sweep())->toBe(0)
        ->and($this->push->sent)->toBe([]);
});

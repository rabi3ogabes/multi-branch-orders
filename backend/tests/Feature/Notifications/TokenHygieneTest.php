<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Models\DeviceTopic;
use App\Domain\Notifications\Push\TopicSubscriptions;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingsService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Notifications\Fakes\FakeWhatsApp;
use Tests\Feature\Notifications\Fakes\RecordingPush;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->push = RecordingPush::install($this->app);
    FakeWhatsApp::install($this->app);

    $this->device = fn (User $user, string $token, ?CarbonImmutable $seen, string $app = 'customer') => Device::query()->create([
        'user_id' => $user->id, 'fcm_token' => $token, 'platform' => 'android', 'app' => $app, 'last_seen_at' => $seen,
    ]);
});

it('subscribes the customer’s installs to the brand and area topics when an order is delivered', function () {
    $phone = ($this->device)($this->kit->customer, 'phone', CarbonImmutable::now());
    ($this->device)($this->kit->northStaff, 'tablet', CarbonImmutable::now(), 'restaurant');
    $order = $this->kit->deliveryOrder($this->kit->north, overrides: ['status' => 'arrived']);

    app(OrderStateMachine::class)->transition($order, OrderStatus::Delivered, Actor::system());

    expect(collect($this->push->topicOps)->map(fn ($op) => $op['op'].':'.$op['topic'].':'.implode(',', $op['tokens']))->sort()->values()->all())
        ->toBe([
            'subscribe:area_'.$this->kit->north->id.':phone',
            'subscribe:brand_'.$this->kit->brand->id.':phone',
        ])
        ->and(DeviceTopic::query()->where('device_id', $phone->id)->count())->toBe(2);

    // A second sync sends nothing: membership is diffed.
    $this->push->topicOps = [];
    app(TopicSubscriptions::class)->sync(Customer::for($this->kit->customer));
    expect($this->push->topicOps)->toBe([]);
});

it('forgets tokens the topic service reports as gone', function () {
    $this->push->gone = ['dead'];
    ($this->device)($this->kit->customer, 'dead', CarbonImmutable::now());
    $this->kit->order($this->kit->north);

    app(TopicSubscriptions::class)->sync(Customer::for($this->kit->customer));

    expect(Device::query()->where('fcm_token', 'dead')->exists())->toBeFalse()
        ->and(DeviceTopic::query()->count())->toBe(0);
});

it('prunes app installs not seen for the configured number of days', function () {
    CarbonImmutable::setTestNow('2026-12-20 03:15:00');
    ($this->device)($this->kit->customer, 'fresh', CarbonImmutable::now()->subDays(10));
    ($this->device)($this->kit->customer, 'stale', CarbonImmutable::now()->subDays(61));
    ($this->device)($this->kit->northStaff, 'staff-stale', CarbonImmutable::now()->subDays(25));
    ($this->device)($this->kit->northStaff, 'staff-fresh', CarbonImmutable::now()->subDays(5));

    // The kit's company keeps staff installs for 20 days; customers (no company) use the platform's 60.
    app(SettingsService::class)->set('notifications.device_prune_days', 20, SettingLevel::Company, $this->kit->company->id);

    $this->artisan('notifications:prune-devices')->assertSuccessful();

    expect(Device::query()->orderBy('fcm_token')->pluck('fcm_token')->all())->toBe(['fresh', 'staff-fresh']);
    CarbonImmutable::setTestNow();
});

it('never prunes more eagerly than a week', function () {
    app(SettingsService::class)->set('notifications.device_prune_days', 1, SettingLevel::Global);
    ($this->device)($this->kit->customer, 'three-days', CarbonImmutable::now()->subDays(3));

    $this->artisan('notifications:prune-devices')->assertSuccessful();

    expect(Device::query()->where('fcm_token', 'three-days')->exists())->toBeTrue();
});

it('schedules the notification automations', function () {
    $this->artisan('schedule:list')->assertSuccessful()
        ->expectsOutputToContain('notifications:watch-sla')
        ->expectsOutputToContain('notifications:daily-summaries')
        ->expectsOutputToContain('notifications:prune-devices');
});

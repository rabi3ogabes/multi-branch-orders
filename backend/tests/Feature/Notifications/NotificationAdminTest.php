<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Identity\Enums\Role;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Reports\NotificationCostReport;
use App\Domain\Notifications\Templates\MessageEvent;
use App\Domain\Notifications\Templates\MessageEvents;
use App\Filament\Pages\NotificationCosts;
use App\Filament\Resources\NotificationLogs\NotificationLogResource;
use App\Filament\Resources\NotificationLogs\Pages\ListNotificationLogs;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    Filament::setCurrentPanel('admin');
    $this->hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();

    $otherCompany = Company::factory()->create();
    $otherBrand = Brand::factory()->for($otherCompany)->create();
    $this->otherBranch = Branch::factory()->for($otherBrand)->at(21.5, 39.2, 5)->create()->refresh();

    $this->row = fn (Branch $branch, array $attributes = []) => NotificationLog::query()->create([
        'company_id' => $branch->company_id, 'brand_id' => $branch->brand_id, 'branch_id' => $branch->id,
        'user_id' => $this->kit->customer->id, 'event' => 'order.accepted', 'channel' => 'push', 'status' => 'sent',
        'cost_minor' => 0, 'currency' => 'SAR', 'sent_at' => CarbonImmutable::now(),
        ...$attributes,
    ]);

    $this->northPush = ($this->row)($this->kit->north);
    $this->northWindow = ($this->row)($this->kit->north, ['channel' => 'whatsapp', 'category' => 'service', 'recipient' => '+966500000001', 'provider_message_id' => 'wamid.1']);
    $this->southPaid = ($this->row)($this->kit->south, ['channel' => 'whatsapp', 'category' => 'utility', 'template' => 'order_status_update', 'cost_minor' => 4, 'provider_message_id' => 'wamid.2']);
    $this->southSkip = ($this->row)($this->kit->south, ['channel' => 'email', 'status' => 'skipped', 'reason' => 'no_email', 'sent_at' => null]);
    $this->foreign = ($this->row)($this->otherBranch, ['cost_minor' => 17, 'channel' => 'whatsapp', 'category' => 'marketing']);
});

it('shows HQ every notification of its company, read-only', function () {
    $this->actingAs($this->hq);

    Livewire::test(ListNotificationLogs::class)
        ->assertCanSeeTableRecords([$this->northPush, $this->northWindow, $this->southPaid, $this->southSkip])
        ->assertCanNotSeeTableRecords([$this->foreign])
        ->assertTableColumnFormattedStateSet('cost_minor', 'SAR 0.04', $this->southPaid)
        ->filterTable('channel', 'whatsapp')
        ->assertCanSeeTableRecords([$this->northWindow, $this->southPaid])
        ->assertCanNotSeeTableRecords([$this->northPush, $this->southSkip]);

    $this->get('/admin/notification-logs')->assertOk();
    $this->get('/admin/notification-logs/'.$this->southPaid->id)->assertOk()->assertSee('order_status_update');
    $this->get('/admin/notification-logs/'.$this->foreign->id)->assertNotFound();
    $this->get('/admin/notification-logs/create')->assertNotFound();
});

it('names every event in words, in both languages, and keeps an unknown code as it is', function (string $locale) {
    app()->setLocale($locale);
    $events = [
        ...array_map(fn (MessageEvent $event) => $event->key, MessageEvents::all()),
        ...array_map(fn (CampaignTrigger $trigger) => 'marketing.'.$trigger->value, CampaignTrigger::cases()),
        'manager.anomaly', 'reports.weekly', 'reports.monthly',
    ];

    foreach ($events as $event) {
        expect(NotificationLogResource::eventLabel($event))->not->toBe($event)->not->toContain('.');
    }
    expect(NotificationLogResource::eventLabel('order.from_the_future'))->toBe('order.from_the_future')
        ->and(NotificationLogResource::eventLabel('odd'))->toBe('odd');
})->with(['en', 'ar']);

it('limits a branch manager to their branch', function () {
    $this->actingAs($this->kit->manager($this->kit->north));

    Livewire::test(ListNotificationLogs::class)
        ->assertCanSeeTableRecords([$this->northPush, $this->northWindow])
        ->assertCanNotSeeTableRecords([$this->southPaid, $this->southSkip, $this->foreign]);

    $this->get('/admin/notification-logs/'.$this->southPaid->id)->assertNotFound();
});

it('limits a brand manager to their brand’s branches', function () {
    $brandManager = User::factory()->staff(Role::BrandManager, $this->kit->company->id)->create();
    $brandManager->managedBrands()->attach($this->kit->brand);
    $this->actingAs($brandManager);

    Livewire::test(ListNotificationLogs::class)
        ->assertCanSeeTableRecords([$this->northPush, $this->southPaid])
        ->assertCanNotSeeTableRecords([$this->foreign]);
});

it('keeps the notification screens to panel users', function () {
    $this->actingAs($this->kit->northStaff)->get('/admin/notification-logs')->assertForbidden();
    $this->actingAs($this->kit->northStaff)->get('/admin/notification-costs')->assertForbidden();
});

it('reports cost by channel, WhatsApp category and day, with the service window at zero', function () {
    $this->actingAs($this->hq);

    $report = (new NotificationCosts)->report();

    expect($report['totals'])->toBe(['cost' => 4, 'sent' => 3, 'free' => 2, 'window_cost' => 0])
        ->and(collect($report['channels'])->firstWhere('channel', 'whatsapp'))->toBe(['channel' => 'whatsapp', 'sent' => 2, 'failed' => 0, 'skipped' => 0, 'cost' => 4])
        ->and(collect($report['channels'])->firstWhere('channel', 'email'))->toBe(['channel' => 'email', 'sent' => 0, 'failed' => 0, 'skipped' => 1, 'cost' => 0])
        ->and(collect($report['categories'])->firstWhere('category', 'service'))->toBe(['category' => 'service', 'sent' => 1, 'cost' => 0])
        ->and(collect($report['categories'])->firstWhere('category', 'utility'))->toBe(['category' => 'utility', 'sent' => 1, 'cost' => 4])
        ->and($report['days'])->toBe([['day' => CarbonImmutable::now()->toDateString(), 'sent' => 3, 'cost' => 4]]);

    $this->get('/admin/notification-costs')->assertOk()
        ->assertSee('SAR 0.04')
        ->assertSee(__('notifications.admin.costs.window_cost'));

    Livewire::test(NotificationCosts::class)->call('setPeriod', 7)->assertSet('days', 7)
        ->call('setPeriod', 5)->assertSet('days', 30);
});

it('counts only the period asked for', function () {
    ($this->row)($this->kit->north, ['cost_minor' => 99])->forceFill(['created_at' => CarbonImmutable::now()->subDays(40)])->save();

    $report = app(NotificationCostReport::class)->build(
        NotificationLog::query()->where('company_id', $this->kit->company->id),
        CarbonImmutable::now()->subDays(30),
        CarbonImmutable::now()->addDay(),
    );

    expect($report['totals']['cost'])->toBe(4);
});

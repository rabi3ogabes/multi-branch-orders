<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\Role;
use App\Domain\Marketing\Broadcasts\BroadcastStatus;
use App\Domain\Marketing\Campaigns\CampaignDefaults;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Models\Broadcast;
use App\Domain\Marketing\Models\Campaign;
use App\Domain\Marketing\Models\CampaignConversion;
use App\Domain\Marketing\Models\CampaignMessage;
use App\Filament\Pages\CampaignDashboard;
use App\Filament\Resources\Broadcasts\Pages\CreateBroadcast;
use App\Filament\Resources\Broadcasts\Pages\EditBroadcast;
use App\Filament\Resources\Broadcasts\Pages\ListBroadcasts;
use App\Filament\Resources\Campaigns\Pages\CreateCampaign;
use App\Filament\Resources\Campaigns\Pages\EditCampaign;
use App\Filament\Resources\Campaigns\Pages\ListCampaigns;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));
    $this->kit = OrderKit::build();
    Filament::setCurrentPanel('admin');
    app(CampaignDefaults::class)->install($this->kit->company);

    $this->hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    $this->otherBrand = Brand::factory()->for($this->kit->company)->create();
    $this->brandManager = User::factory()->staff(Role::BrandManager, $this->kit->company->id)->create()->refresh();
    $this->brandManager->managedBrands()->attach($this->kit->brand);

    $foreign = Company::factory()->create();
    app(CampaignDefaults::class)->install($foreign);
    $this->foreignCampaign = Campaign::query()->where('company_id', $foreign->id)->firstOrFail();

    $this->welcome = Campaign::query()->where('company_id', $this->kit->company->id)->where('trigger', 'welcome')->sole();
    $this->otherOverride = Campaign::query()->create([
        'company_id' => $this->kit->company->id, 'brand_id' => $this->otherBrand->id, 'trigger' => 'moment', 'name' => 'Other moments', 'enabled' => true,
    ]);

    $this->broadcast = fn (?int $brandId, array $attributes = []) => Broadcast::query()->create([
        'company_id' => $this->kit->company->id, 'brand_id' => $brandId, 'name' => 'Weekend '.($brandId ?? 'all'),
        'segment' => [], 'variants' => [['key' => 'A', 'weight' => 1, 'copy' => ['en' => ['title' => 'Hi', 'body' => 'There']]]],
        'channel' => 'auto', 'status' => BroadcastStatus::Draft, ...$attributes,
    ]);
});

it('shows HQ every campaign and broadcast of its company', function () {
    $this->actingAs($this->hq);
    $mine = ($this->broadcast)($this->kit->brand->id);
    $all = ($this->broadcast)(null);

    Livewire::test(ListCampaigns::class)
        ->assertCanSeeTableRecords([$this->welcome, $this->otherOverride])
        ->assertCanNotSeeTableRecords([$this->foreignCampaign]);
    Livewire::test(ListBroadcasts::class)->assertCanSeeTableRecords([$mine, $all]);

    $this->get('/admin/campaigns')->assertOk();
    $this->get('/admin/campaigns/'.$this->welcome->id.'/edit')->assertOk();
    $this->get('/admin/campaigns/'.$this->foreignCampaign->id.'/edit')->assertNotFound();
    $this->get('/admin/campaigns/create')->assertOk();
    $this->get('/admin/broadcasts')->assertOk();
    $this->get('/admin/broadcasts/create')->assertOk();
    $this->get('/admin/broadcasts/'.$all->id.'/edit')->assertOk();
    $this->get('/admin/campaign-dashboard')->assertOk();
});

it('edits a company campaign: rules, reward and copy', function () {
    $this->actingAs($this->hq);
    $campaign = Campaign::query()->where('company_id', $this->kit->company->id)->where('trigger', 'abandoned_cart')->sole();

    Livewire::test(EditCampaign::class, ['record' => $campaign->id])
        ->fillForm([
            'name' => 'Cart nudge', 'enabled' => false, 'cooldown_hours' => 12,
            'params.after_minutes' => 90,
            'reward.type' => 'percent', 'reward.percent' => 10, 'reward.valid_days' => 2,
            'copy.en.title' => 'Your cart misses you',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $campaign->refresh();
    expect($campaign->name)->toBe('Cart nudge')
        ->and($campaign->enabled)->toBeFalse()
        ->and($campaign->cooldown_hours)->toBe(12)
        ->and($campaign->params['after_minutes'])->toBe(90)
        ->and($campaign->reward)->toMatchArray(['type' => 'percent', 'value' => 10])
        ->and($campaign->copy['en']['title'])->toBe('Your cart misses you')
        ->and($campaign->trigger)->toBe(CampaignTrigger::AbandonedCart)
        ->and($campaign->brand_id)->toBeNull();
});

it('scopes a brand manager to their brand, with company defaults read-only', function () {
    $this->actingAs($this->brandManager);
    $mine = ($this->broadcast)($this->kit->brand->id);
    $companyWide = ($this->broadcast)(null);
    $theirs = ($this->broadcast)($this->otherBrand->id);

    Livewire::test(ListCampaigns::class)
        ->assertCanSeeTableRecords([$this->welcome])
        ->assertCanNotSeeTableRecords([$this->otherOverride, $this->foreignCampaign]);
    Livewire::test(ListBroadcasts::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$companyWide, $theirs]);

    $this->get('/admin/campaigns/'.$this->welcome->id.'/edit')->assertForbidden();
    $this->get('/admin/campaigns/'.$this->otherOverride->id.'/edit')->assertNotFound();
    $this->get('/admin/broadcasts/'.$theirs->id.'/edit')->assertNotFound();
    $this->get('/admin/broadcasts/'.$mine->id.'/edit')->assertOk();
    $this->get('/admin/campaign-dashboard')->assertOk();
});

it('lets a brand manager customise a default for their brand only', function () {
    $this->actingAs($this->brandManager);

    Livewire::test(ListCampaigns::class)->callTableAction('customize', $this->welcome)->assertHasNoTableActionErrors();
    Livewire::test(ListCampaigns::class)->callTableAction('customize', $this->welcome, data: ['brand_id' => $this->otherBrand->id]);
    expect(Campaign::query()->where('brand_id', $this->otherBrand->id)->where('trigger', 'welcome')->exists())->toBeFalse();

    $override = Campaign::query()->where('brand_id', $this->kit->brand->id)->where('trigger', 'welcome')->sole();
    expect($override->company_id)->toBe($this->kit->company->id);

    Livewire::test(CreateCampaign::class)
        ->fillForm(['trigger' => 'moment', 'brand_id' => $this->otherBrand->id, 'name' => 'Not mine', 'enabled' => true])
        ->call('create')
        ->assertHasErrors();

    Livewire::test(CreateCampaign::class)
        ->fillForm(['trigger' => 'welcome', 'brand_id' => $this->kit->brand->id, 'name' => 'Twice', 'enabled' => true])
        ->call('create')
        ->assertHasErrors();

    expect(Campaign::query()->where('name', 'Not mine')->orWhere('name', 'Twice')->exists())->toBeFalse();
});

it('creates a broadcast scheduled in company time, and a draft without a time', function () {
    $this->actingAs($this->brandManager);

    Livewire::test(CreateBroadcast::class)
        ->fillForm([
            'name' => 'Friday lunch', 'brand_id' => $this->kit->brand->id, 'channel' => 'push', 'link' => '/b/burger-house',
            'scheduled_at' => '2026-12-18 12:00:00',
            'segment.segment' => ['vip', 'active'], 'segment.min_orders' => 2,
            'variants' => [
                ['key' => 'A', 'weight' => 2, 'copy' => ['en' => ['title' => 'Lunch?', 'body' => 'Burgers are hot.'], 'ar' => ['title' => 'غداء؟', 'body' => 'البرجر جاهز.']], 'reward' => ['type' => 'none']],
                ['key' => 'B', 'weight' => 1, 'copy' => ['en' => ['title' => 'Lunch deal', 'body' => 'Code {code}'], 'ar' => ['title' => 'عرض الغداء', 'body' => '{code}']], 'reward' => ['type' => 'percent', 'percent' => 15, 'valid_days' => 1]],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $broadcast = Broadcast::query()->where('name', 'Friday lunch')->sole();
    expect($broadcast->status)->toBe(BroadcastStatus::Scheduled)
        ->and($broadcast->scheduled_at?->toIso8601String())->toBe('2026-12-18T09:00:00+00:00') // noon in Riyadh
        ->and($broadcast->company_id)->toBe($this->kit->company->id)
        ->and($broadcast->created_by)->toBe($this->brandManager->id)
        ->and($broadcast->segment)->toMatchArray(['segment' => ['vip', 'active'], 'min_orders' => 2])
        ->and(array_column($broadcast->variants, 'key'))->toBe(['A', 'B'])
        ->and($broadcast->variants[1]['reward'])->toMatchArray(['type' => 'percent', 'value' => 15]);

    Livewire::test(EditBroadcast::class, ['record' => $broadcast->id])->callAction('cancel');
    expect($broadcast->refresh()->status)->toBe(BroadcastStatus::Cancelled);
});

it('reports sends, opens, orders and revenue per campaign and variant', function () {
    $this->actingAs($this->hq);
    $customer = Customer::for($this->kit->customer);
    $broadcast = ($this->broadcast)(null, ['status' => BroadcastStatus::Sent]);

    $message = fn (array $attributes) => CampaignMessage::query()->create([
        'company_id' => $this->kit->company->id, 'customer_id' => $customer->id, 'token' => CampaignMessage::newToken(),
        'outcome' => 'sent', 'channel' => 'push', 'sent_at' => CarbonImmutable::now()->subDay(), ...$attributes,
    ]);
    $a1 = $message(['broadcast_id' => $broadcast->id, 'trigger' => 'broadcast', 'variant' => 'A', 'dedupe_key' => 'broadcast', 'opened_at' => CarbonImmutable::now()]);
    $message(['broadcast_id' => $broadcast->id, 'trigger' => 'broadcast', 'variant' => 'B', 'dedupe_key' => 'broadcast', 'customer_id' => Customer::for(User::factory()->customer()->create())->id]);
    $w = $message(['campaign_id' => $this->welcome->id, 'trigger' => 'welcome', 'dedupe_key' => 'welcome']);
    $message(['campaign_id' => $this->welcome->id, 'trigger' => 'welcome', 'dedupe_key' => 'old', 'sent_at' => CarbonImmutable::now()->subDays(60)]);

    $order = $this->kit->order($this->kit->north, ['total' => 6400]);
    CampaignConversion::query()->create(['order_id' => $order->id, 'campaign_message_id' => $a1->id, 'via' => 'open', 'status' => 'delivered', 'revenue_minor' => 6400, 'attributed_at' => CarbonImmutable::now()]);
    $cancelled = $this->kit->order($this->kit->north, ['total' => 999]);
    CampaignConversion::query()->create(['order_id' => $cancelled->id, 'campaign_message_id' => $w->id, 'via' => 'open', 'status' => 'cancelled', 'revenue_minor' => 0, 'attributed_at' => CarbonImmutable::now()]);

    $page = Livewire::test(CampaignDashboard::class)->call('preset', 30)->assertOk()->assertSee('Weekend all');
    $report = $page->instance()->report();

    expect($report['totals'])->toBe(['sends' => 3, 'opens' => 1, 'orders' => 1, 'revenue' => 6400, 'open_rate' => 33.3, 'conversion_rate' => 33.3]);
    $rows = collect($report['rows']);
    expect($rows->firstWhere('variant', 'A'))->toMatchArray(['kind' => 'broadcast', 'sends' => 1, 'opens' => 1, 'orders' => 1, 'revenue' => 6400, 'open_rate' => 100.0])
        ->and($rows->firstWhere('variant', 'B'))->toMatchArray(['sends' => 1, 'orders' => 0])
        ->and($rows->firstWhere('trigger', 'welcome'))->toMatchArray(['kind' => 'campaign', 'sends' => 1, 'orders' => 0, 'revenue' => 0]);

    $this->actingAs($this->brandManager);
    expect(Livewire::test(CampaignDashboard::class)->instance()->report()['totals']['sends'])->toBe(0);
});

it('keeps branch managers and customers out', function () {
    $manager = $this->kit->manager($this->kit->north);

    $this->actingAs($manager)->get('/admin/campaigns')->assertForbidden();
    $this->actingAs($manager)->get('/admin/broadcasts')->assertForbidden();
    $this->actingAs($manager)->get('/admin/campaign-dashboard')->assertForbidden();
    $this->actingAs($this->kit->customer)->get('/admin/campaigns')->assertForbidden();
});

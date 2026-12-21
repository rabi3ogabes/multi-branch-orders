<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Marketing\Campaigns\CampaignCatalog;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Campaigns\DatabaseCampaignCatalog;
use App\Domain\Marketing\Models\Campaign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->brand = Brand::factory()->for($this->company)->create();
    $this->catalog = app(CampaignCatalog::class);
});

it('installs one enabled company campaign per trigger, idempotently', function () {
    $this->artisan('campaigns:install-defaults')->assertSuccessful();

    $campaigns = Campaign::query()->where('company_id', $this->company->id)->get();
    expect($campaigns)->toHaveCount(count(CampaignTrigger::cases()) - 1)
        ->and($campaigns->pluck('brand_id')->unique()->all())->toBe([null])
        ->and($campaigns->every(fn (Campaign $c) => $c->enabled))->toBeTrue()
        ->and($campaigns->firstWhere('trigger', CampaignTrigger::Broadcast))->toBeNull();

    $rewards = $campaigns->mapWithKeys(fn (Campaign $c) => [$c->trigger->value => $c->reward])->all();
    expect($rewards['cross_brand'])->toMatchArray(['type' => 'percent', 'value' => 15])
        ->and($rewards['idle_capacity'])->toMatchArray(['type' => 'percent', 'value' => 20])
        ->and($rewards['moment'])->toMatchArray(['type' => 'percent', 'value' => 10])
        ->and($rewards['welcome'])->toBeNull()
        ->and($rewards['win_back'])->toBeNull()
        ->and($rewards['birthday'])->toMatchArray(['type' => 'percent', 'value' => 20, 'valid_days' => 7]);

    Campaign::query()->where('trigger', 'welcome')->update(['enabled' => false, 'name' => 'Hello!']);
    $this->artisan('campaigns:install-defaults', ['--company' => $this->company->id])->assertSuccessful();

    expect(Campaign::query()->count())->toBe(count(CampaignTrigger::cases()) - 1)
        ->and(Campaign::query()->where('trigger', 'welcome')->sole()->only(['enabled', 'name']))->toBe(['enabled' => false, 'name' => 'Hello!']);
});

it('reports an unknown company', function () {
    $this->artisan('campaigns:install-defaults', ['--company' => 999999])->assertFailed();
});

it('is seeded for every company', function () {
    $this->seed();

    expect(Campaign::query()->whereNull('brand_id')->count())->toBe(Company::query()->count() * (count(CampaignTrigger::cases()) - 1));
});

it('merges stored params over the trigger defaults and falls back to the default cooldown', function () {
    Campaign::query()->create([
        'company_id' => $this->company->id, 'trigger' => 'idle_capacity', 'name' => 'Idle', 'enabled' => true,
        'params' => ['offer_minutes' => 45], 'reward' => (new CouponSpec('percent', 25, validDays: 1))->toArray(),
    ]);

    $config = $this->catalog->find(CampaignTrigger::IdleCapacity, $this->company->id, $this->brand->id);

    expect($config->params)->toBe(['load_below_percent' => 30, 'for_minutes' => 20, 'offer_minutes' => 45])
        ->and($config->cooldownHours)->toBe(24)
        ->and($config->brandId)->toBeNull()
        ->and($config->reward)->toEqual(new CouponSpec('percent', 25, validDays: 1));
});

it('lets a brand override the company default', function () {
    $default = Campaign::query()->create(['company_id' => $this->company->id, 'trigger' => 'moment', 'name' => 'Moments', 'enabled' => true]);
    $override = Campaign::query()->create([
        'company_id' => $this->company->id, 'brand_id' => $this->brand->id, 'trigger' => 'moment', 'name' => 'Brand moments',
        'enabled' => false, 'cooldown_hours' => 6, 'copy' => ['en' => ['title' => 'Lunch at {brand}', 'body' => 'Hot and fast.']],
    ]);
    $otherBrand = Brand::factory()->for($this->company)->create();

    $brand = $this->catalog->find(CampaignTrigger::Moment, $this->company->id, $this->brand->id);
    expect($brand->id)->toBe($override->id)
        ->and($brand->enabled)->toBeFalse()
        ->and($brand->cooldownHours)->toBe(6)
        ->and($brand->text('en', ['brand' => 'Burger House']))->toBe(['title' => 'Lunch at Burger House', 'body' => 'Hot and fast.']);

    expect($this->catalog->find(CampaignTrigger::Moment, $this->company->id, $otherBrand->id)->id)->toBe($default->id)
        ->and($this->catalog->find(CampaignTrigger::Moment, $this->company->id)->id)->toBe($default->id)
        ->and($this->catalog->find(CampaignTrigger::Welcome, $this->company->id))->toBeNull()
        ->and($this->catalog->find(CampaignTrigger::Broadcast, $this->company->id))->toBeNull();
});

it('fills missing copy from campaigns.php, then from a generic line', function () {
    Campaign::query()->create([
        'company_id' => $this->company->id, 'trigger' => 'birthday', 'name' => 'Birthday', 'enabled' => true,
        'copy' => ['en' => ['title' => 'Happy birthday, {name}!', 'body' => '']],
    ]);

    Lang::addLines(['campaigns.birthday.body' => 'Here are {points} points on us.'], 'en');
    $config = $this->catalog->find(CampaignTrigger::Birthday, $this->company->id);

    expect($config->text('en', ['name' => 'Sara', 'points' => 200]))->toBe(['title' => 'Happy birthday, Sara!', 'body' => 'Here are 200 points on us.']);

    // No campaigns.php line: the generic marketing line, else a built-in sentence.
    $catalog = app(DatabaseCampaignCatalog::class);
    Lang::addLines(['marketing.fallback_copy.title' => 'Just for you'], 'zz');

    expect($catalog->defaultText(CampaignTrigger::PointsExpiring, 'title', 'zz'))->toBe('Just for you')
        ->and($catalog->defaultText(CampaignTrigger::PointsExpiring, 'title', 'yy'))->toBe('Something new for you')
        ->and($config->copy['ar']['title'])->not->toBe('');
});

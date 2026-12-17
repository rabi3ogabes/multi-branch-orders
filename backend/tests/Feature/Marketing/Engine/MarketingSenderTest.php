<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Identity\Models\Device;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\MarketingMessage;
use App\Domain\Marketing\Campaigns\MarketingSender;
use App\Domain\Marketing\Campaigns\RetryMarketingMessage;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Models\Campaign;
use App\Domain\Marketing\Models\CampaignMessage;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Marketing\Engine\EngineKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    // 12:00 in Riyadh: outside the default quiet hours (23:00–09:00).
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));
    $this->engine = EngineKit::build($this->app);

    Campaign::query()->where('trigger', 'abandoned_cart')->update(['copy' => [
        'en' => ['title' => 'Still hungry, {name}?', 'body' => 'Your {brand} cart is waiting.'],
        'ar' => ['title' => 'ما زلت جائعًا يا {name}؟', 'body' => 'سلتك من {brand} بانتظارك.'],
    ]]);
});

it('records the message with a token and pushes it with tracking data and localized words', function () {
    $outcome = $this->engine->send(CampaignTrigger::AbandonedCart, 'cart:1', vars: ['brand' => 'Burger House'], link: '/b/burger-house');

    expect($outcome)->toBe(SendOutcome::Sent);

    $message = CampaignMessage::query()->sole();
    expect($message->outcome)->toBe(SendOutcome::Sent)
        ->and($message->trigger)->toBe(CampaignTrigger::AbandonedCart)
        ->and($message->campaign_id)->toBe($this->engine->campaign(CampaignTrigger::AbandonedCart)->id)
        ->and($message->broadcast_id)->toBeNull()
        ->and($message->customer_id)->toBe($this->engine->customer->id)
        ->and($message->branch_id)->toBe($this->engine->kit->north->id)
        ->and($message->channel)->toBe('push')
        ->and($message->sent_at?->toIso8601String())->toBe(CarbonImmutable::now()->toIso8601String())
        ->and(strlen($message->token))->toBe(32)
        ->and($message->token)->toMatch('/^[A-Za-z0-9]{32}$/');

    $push = $this->engine->push->ofType('marketing');
    expect($push)->toHaveCount(1);
    $sent = $push[0]['message'];
    expect($sent->data)->toBe([
        'type' => 'marketing',
        'mc' => $message->token,
        'link' => '/b/burger-house?mc='.$message->token,
    ])
        ->and($sent->notification?->title)->toBe('Still hungry, Sara?')
        ->and($sent->notification?->body)->toBe('Your Burger House cart is waiting.')
        ->and($sent->link)->toBe('/b/burger-house?mc='.$message->token);

    $log = NotificationLog::query()->where('channel', 'push')->sole();
    expect($log->event)->toBe('marketing.abandoned_cart')
        ->and($log->meta['campaign_message_id'] ?? null)->toBe($message->id)
        ->and($message->meta['notification_log_ids'] ?? [])->toContain($log->id);
});

it('speaks the customer’s language and honours a custom push type', function () {
    $this->engine->kit->customer->forceFill(['locale' => 'ar'])->save();
    Device::query()->update(['locale' => 'ar']);

    app(MarketingSender::class)->send(new MarketingMessage(
        campaign: $this->engine->campaign(CampaignTrigger::AbandonedCart),
        customer: $this->engine->customer->refresh(),
        dedupeKey: 'cart:ar',
        vars: ['brand' => 'برجر هاوس'],
        pushType: 'marketing.cart',
    ));

    $sent = $this->engine->push->ofType('marketing.cart')[0]['message'];
    expect($sent->notification?->title)->toBe('ما زلت جائعًا يا Sara؟')
        ->and($sent->data['link'])->toStartWith('/?mc=');
});

it('does nothing for a switched-off campaign', function () {
    Campaign::query()->where('trigger', 'abandoned_cart')->update(['enabled' => false]);

    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:1'))->toBe(SendOutcome::Disabled)
        ->and(CampaignMessage::query()->count())->toBe(0)
        ->and($this->engine->push->sent)->toBe([]);
});

it('never sends the same dedupe key twice', function () {
    expect($this->engine->send(CampaignTrigger::RatingRequest, 'order:7'))->toBe(SendOutcome::Sent)
        ->and($this->engine->send(CampaignTrigger::RatingRequest, 'order:7'))->toBe(SendOutcome::Duplicate)
        ->and($this->engine->send(CampaignTrigger::RatingRequest, 'order:8'))->toBe(SendOutcome::Sent)
        ->and(CampaignMessage::query()->count())->toBe(2);
});

it('waits out the campaign cooldown', function () {
    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:1'))->toBe(SendOutcome::Sent);

    $this->travel(23)->hours();
    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:2'))->toBe(SendOutcome::Cooldown);

    $this->travel(2)->hours();
    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:3'))->toBe(SendOutcome::Sent);
});

it('uses a stored cooldown over the trigger default', function () {
    Campaign::query()->where('trigger', 'abandoned_cart')->update(['cooldown_hours' => 2]);

    $this->engine->send(CampaignTrigger::AbandonedCart, 'cart:1');
    $this->travel(3)->hours();

    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:2'))->toBe(SendOutcome::Sent);
});

it('cools cross-brand discovery down per brand', function () {
    $otherBrand = Brand::factory()->for($this->engine->kit->company)->create();

    expect($this->engine->send(CampaignTrigger::CrossBrand, 'brand:'.$this->engine->kit->brand->id, brandId: $this->engine->kit->brand->id))->toBe(SendOutcome::Sent)
        ->and($this->engine->send(CampaignTrigger::CrossBrand, 'brand:'.$otherBrand->id, brandId: $otherBrand->id))->toBe(SendOutcome::Sent)
        ->and($this->engine->send(CampaignTrigger::CrossBrand, 'brand:'.$this->engine->kit->brand->id.':again', brandId: $this->engine->kit->brand->id))->toBe(SendOutcome::Cooldown);
});

it('defers a message in quiet hours and sends it when they end', function () {
    Queue::fake();
    // 23:30 in Riyadh.
    $this->travelTo(CarbonImmutable::parse('2026-12-17 20:30:00', 'UTC'));

    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:night'))->toBe(SendOutcome::QuietHours)
        ->and(CampaignMessage::query()->count())->toBe(0);

    $job = null;
    Queue::assertPushed(RetryMarketingMessage::class, function (RetryMarketingMessage $pushed) use (&$job) {
        $job = $pushed;

        // 09:00 the next morning in Riyadh.
        return $pushed->notBefore->equalTo(CarbonImmutable::parse('2026-12-18 06:00:00', 'UTC'))
            && $pushed->delay instanceof DateTimeInterface
            && CarbonImmutable::instance($pushed->delay)->equalTo($pushed->notBefore);
    });

    // Run early (a queue that ignores delays): it hands itself back.
    expect(app()->call([$job, 'handle']))->toBeNull()
        ->and(CampaignMessage::query()->count())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-12-18 06:00:00', 'UTC'));
    expect(app()->call([$job, 'handle']))->toBe(SendOutcome::Sent)
        ->and(CampaignMessage::query()->sole()->dedupe_key)->toBe('cart:night');

    // Every check runs again on retry: a second retry is a duplicate.
    expect(app()->call([$job, 'handle']))->toBe(SendOutcome::Duplicate);
});

it('drops a deferred message whose campaign was switched off meanwhile', function () {
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 22:00:00', 'UTC'));
    $this->engine->send(CampaignTrigger::AbandonedCart, 'cart:night');

    $job = null;
    Queue::assertPushed(RetryMarketingMessage::class, function (RetryMarketingMessage $pushed) use (&$job) {
        $job = $pushed;

        return true;
    });

    Campaign::query()->where('trigger', 'abandoned_cart')->update(['enabled' => false]);
    $this->travelTo(CarbonImmutable::parse('2026-12-18 06:05:00', 'UTC'));

    expect(app()->call([$job, 'handle']))->toBe(SendOutcome::Disabled);
});

it('reads quiet hours in the branch timezone', function () {
    Queue::fake();
    $this->engine->kit->north->forceFill(['timezone' => 'Europe/London'])->save();
    // 21:00 UTC: quiet in Riyadh (00:00) but 21:00 in London.
    $this->travelTo(CarbonImmutable::parse('2026-12-17 21:00:00', 'UTC'));

    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:london'))->toBe(SendOutcome::Sent);
});

it('caps marketing per customer per week, rating requests excepted', function () {
    app(SettingsService::class)->set('marketing.max_push_per_week', 2, SettingLevel::Company, $this->engine->kit->company->id);
    Campaign::query()->update(['cooldown_hours' => 0]);

    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:1'))->toBe(SendOutcome::Sent);
    $this->travel(1)->day();
    expect($this->engine->send(CampaignTrigger::Moment, 'moment:lunch'))->toBe(SendOutcome::Sent);
    $this->travel(1)->day();
    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:2'))->toBe(SendOutcome::Capped)
        ->and($this->engine->send(CampaignTrigger::RatingRequest, 'order:9'))->toBe(SendOutcome::Sent);

    // Another customer has their own allowance.
    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:1', $this->engine->anotherCustomer()))->toBe(SendOutcome::Sent);

    // A week after the first one, a slot frees up.
    $this->travel(5)->days();
    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:3'))->toBe(SendOutcome::Sent);
});

it('respects marketing opt-outs', function () {
    $this->engine->customer->forceFill(['push_marketing' => false, 'wa_opt_in' => false])->save();

    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:1', $this->engine->customer->refresh()))->toBe(SendOutcome::OptedOut)
        ->and(CampaignMessage::query()->count())->toBe(0);
});

it('reports unreachable when no channel gets through, and keeps the record', function () {
    Device::query()->delete();

    expect($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:1'))->toBe(SendOutcome::Unreachable);

    $message = CampaignMessage::query()->sole();
    expect($message->outcome)->toBe(SendOutcome::Unreachable)
        ->and($message->sent_at)->toBeNull()
        ->and($this->engine->send(CampaignTrigger::AbandonedCart, 'cart:1'))->toBe(SendOutcome::Duplicate);
});

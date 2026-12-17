<?php

use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Models\Campaign;
use App\Domain\Marketing\Models\CampaignMessage;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Triggers\AbandonedCartTrigger;
use App\Domain\Marketing\Triggers\RatingRequestTrigger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Marketing\Engine\EngineKit;

/*
 * The triggers with the platform's real campaign catalog and sender: the
 * company's default campaigns, the send gate and the push router.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-20 09:00:00'); // 12:00 in Riyadh
    $this->engine = EngineKit::build($this->app);
    $this->kit = $this->engine->kit;
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('sends an abandoned-cart push with a personal voucher through the real sender, once', function () {
    Campaign::query()->where('company_id', $this->kit->company->id)->where('trigger', 'abandoned_cart')
        ->update(['reward' => json_encode(['type' => 'free_delivery', 'value' => 0, 'max_discount' => null, 'min_subtotal' => 0, 'valid_days' => 2])]);
    $this->actingAsApp($this->kit->customer, 'customer')
        ->putJson('/api/v1/me/cart', ['brand_slug' => 'burger-house', 'branch_id' => null, 'items' => $this->kit->cart(), 'subtotal' => 6200, 'currency' => 'SAR'])
        ->assertNoContent();

    CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(31));
    expect(app(AbandonedCartTrigger::class)->run())->toBe(1);

    $record = CampaignMessage::query()->sole();
    $push = $this->engine->push->ofType('marketing');
    expect($push)->toHaveCount(1)
        ->and($record->customer_id)->toBe($this->engine->customer->id)
        ->and($record->coupon_id)->not->toBeNull()
        ->and($push[0]['message']->data['link'])->toStartWith('/b/burger-house?cart=1');

    $coupon = Coupon::query()->findOrFail($record->coupon_id);
    expect($coupon->customer_id)->toBe($this->engine->customer->id)
        ->and($push[0]['message']->notification?->body)->toContain($coupon->code);

    expect(app(AbandonedCartTrigger::class)->run())->toBe(0)
        ->and($this->engine->push->ofType('marketing'))->toHaveCount(1);
});

it('asks for a rating with its own push type through the real sender', function () {
    $order = $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()]);

    CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(21));
    expect(app(RatingRequestTrigger::class)->run())->toBe(1);

    $push = $this->engine->push->ofType('rating.request');
    expect($push)->toHaveCount(1)
        ->and($push[0]['message']->data['link'])->toContain('/orders/'.$order->code)
        ->and(CampaignMessage::query()->sole()->campaign_id)->toBe($this->engine->campaign(CampaignTrigger::RatingRequest)->id);
});

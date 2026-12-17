<?php

use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Models\CampaignConversion;
use App\Domain\Marketing\Models\CampaignMessage;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Marketing\Engine\EngineKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));
    $this->engine = EngineKit::build($this->app);
    $this->kit = $this->engine->kit;

    $this->message = function (CampaignTrigger $trigger, string $key, ?CarbonImmutable $openedAt = null, ?int $couponId = null): CampaignMessage {
        $this->engine->send($trigger, $key);
        $message = CampaignMessage::query()->where('dedupe_key', $key)->sole();
        $message->forceFill(['opened_at' => $openedAt, 'coupon_id' => $couponId])->save();

        return $message;
    };

    $this->place = fn (array $overrides = []): Order => $this->kit->order($this->kit->north, [
        'status' => 'placed', 'customer_id' => $this->engine->customer->id, 'total' => 7300, 'created_at' => CarbonImmutable::now(), ...$overrides,
    ]);

    $this->leavePlaced = fn (Order $order) => app(OrderStateMachine::class)->transition($order, OrderStatus::Accepted, Actor::system());
    $this->conversion = fn (Order $order) => CampaignConversion::query()->where('order_id', $order->id)->first();
});

it('credits the latest message opened within the window when the order leaves placed', function () {
    $older = ($this->message)(CampaignTrigger::RatingRequest, 'order:1', CarbonImmutable::now()->subHours(30));
    $latest = ($this->message)(CampaignTrigger::AbandonedCart, 'cart:1', CarbonImmutable::now()->subHours(2));
    ($this->message)(CampaignTrigger::Moment, 'moment:1'); // never opened

    $order = ($this->place)();
    expect(($this->conversion)($order))->toBeNull();

    ($this->leavePlaced)($order);

    $conversion = ($this->conversion)($order);
    expect($conversion->campaign_message_id)->toBe($latest->id)
        ->and($conversion->via)->toBe(CampaignConversion::VIA_OPEN)
        ->and($conversion->status)->toBe(CampaignConversion::PENDING)
        ->and($conversion->revenue_minor)->toBe(0)
        ->and($older->id)->not->toBe($latest->id);
});

it('prefers the message whose coupon the order used, however old', function () {
    $coupon = Coupon::query()->create([
        'company_id' => $this->kit->company->id, 'customer_id' => $this->engine->customer->id, 'code' => 'MKT-1',
        'type' => CouponType::Percent, 'value' => 10, 'reason' => 'campaign',
    ]);
    $byCoupon = ($this->message)(CampaignTrigger::WinBack, 'winback:30', couponId: $coupon->id);
    $this->travel(10)->days();
    ($this->message)(CampaignTrigger::AbandonedCart, 'cart:2', CarbonImmutable::now()->subMinutes(5));

    $order = ($this->place)(['coupon_id' => $coupon->id]);
    ($this->leavePlaced)($order);

    expect(($this->conversion)($order)->campaign_message_id)->toBe($byCoupon->id)
        ->and(($this->conversion)($order)->via)->toBe(CampaignConversion::VIA_COUPON);
});

it('credits nothing when the open is older than the window, or after the order', function () {
    config(['marketing.attribution_hours' => 24]);
    ($this->message)(CampaignTrigger::AbandonedCart, 'cart:old', CarbonImmutable::now()->subHours(25));
    ($this->message)(CampaignTrigger::Moment, 'moment:later', CarbonImmutable::now()->addMinutes(10));

    $order = ($this->place)();
    ($this->leavePlaced)($order);

    expect(($this->conversion)($order))->toBeNull();
});

it('ignores other customers’ opens', function () {
    $other = $this->engine->anotherCustomer();
    $this->engine->send(CampaignTrigger::AbandonedCart, 'cart:other', $other);
    CampaignMessage::query()->update(['opened_at' => CarbonImmutable::now()->subHour()]);

    $order = ($this->place)();
    ($this->leavePlaced)($order);

    expect(($this->conversion)($order))->toBeNull();
});

it('books revenue at delivery and zeroes it on cancellation', function () {
    ($this->message)(CampaignTrigger::AbandonedCart, 'cart:1', CarbonImmutable::now()->subHour());
    $delivered = ($this->place)();
    ($this->leavePlaced)($delivered);

    OrderStatusChanged::dispatch($delivered->refresh(), OrderStatus::Arrived, OrderStatus::Delivered, Actor::system());
    expect(($this->conversion)($delivered)->status)->toBe(CampaignConversion::DELIVERED)
        ->and(($this->conversion)($delivered)->revenue_minor)->toBe(7300);

    OrderStatusChanged::dispatch($delivered, OrderStatus::Delivered, OrderStatus::Refunded, Actor::system());
    expect(($this->conversion)($delivered)->status)->toBe(CampaignConversion::CANCELLED)
        ->and(($this->conversion)($delivered)->revenue_minor)->toBe(0);

    $cancelled = ($this->place)(['total' => 4000]);
    ($this->leavePlaced)($cancelled);
    app(OrderStateMachine::class)->transition($cancelled->refresh(), OrderStatus::CancelledByBranch, Actor::system(), ['reason' => 'closed']);

    expect(($this->conversion)($cancelled)->status)->toBe(CampaignConversion::CANCELLED)
        ->and(($this->conversion)($cancelled)->revenue_minor)->toBe(0);
});

it('attributes an order only once', function () {
    ($this->message)(CampaignTrigger::AbandonedCart, 'cart:1', CarbonImmutable::now()->subHour());
    $order = ($this->place)();
    ($this->leavePlaced)($order);
    OrderStatusChanged::dispatch($order->refresh(), OrderStatus::Placed, OrderStatus::Accepted, Actor::system());

    expect(CampaignConversion::query()->count())->toBe(1);
});

it('records opens through the public endpoint', function () {
    $message = ($this->message)(CampaignTrigger::AbandonedCart, 'cart:1');

    $this->postJson('/api/v1/marketing/opens', ['token' => $message->token])->assertNoContent();
    $openedAt = $message->refresh()->opened_at;
    expect($openedAt?->equalTo(CarbonImmutable::now()))->toBeTrue();

    // A second open keeps the first time.
    $this->travel(1)->hour();
    $this->postJson('/api/v1/marketing/opens', ['token' => $message->token])->assertNoContent();
    expect($message->refresh()->opened_at->equalTo($openedAt))->toBeTrue();

    // Unknown and malformed tokens look the same from outside.
    $this->postJson('/api/v1/marketing/opens', ['token' => str_repeat('x', 32)])->assertNoContent();
    $this->postJson('/api/v1/marketing/opens', ['token' => 'short'])->assertNoContent();
    $this->postJson('/api/v1/marketing/opens', [])->assertUnprocessable();
});

it('throttles the opens endpoint', function () {
    foreach (range(1, 30) as $i) {
        $this->postJson('/api/v1/marketing/opens', ['token' => str_repeat('a', 32)])->assertNoContent();
    }

    $this->postJson('/api/v1/marketing/opens', ['token' => str_repeat('a', 32)])->assertTooManyRequests();
});

<?php

use App\Domain\Marketing\Models\Coupon;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Orders\AcceptanceMonitor;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;
use App\Domain\Orders\Events\OrderRerouted;
use App\Domain\Orders\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->monitor = app(AcceptanceMonitor::class);
    $this->place = function (array $payload = []): Order {
        $code = $this->actingAsApp($this->kit->customer, 'customer')
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/orders', $this->kit->delivery($payload))
            ->assertCreated()
            ->json('data.code');

        return Order::query()->where('code', $code)->sole();
    };
    $this->at = function (int $seconds, Order $order): Order {
        $this->travelTo($order->pending_since->addSeconds($seconds));
        $this->monitor->sweep();

        return $order->refresh();
    };
});

it('re-alarms at 60s, calls the manager at 120s and reroutes at 180s', function () {
    Event::fake([OrderAcceptanceEscalated::class, OrderRerouted::class]);
    $order = ($this->place)();
    $placedAt = $order->pending_since;
    expect($order->branch_id)->toBe($this->kit->north->id);

    expect(($this->at)(59, $order)->escalation_level)->toBe(0);
    Event::assertNotDispatched(OrderAcceptanceEscalated::class);

    expect(($this->at)(60, $order)->escalation_level)->toBe(1);
    Event::assertDispatched(OrderAcceptanceEscalated::class, fn ($e) => $e->level === 1 && $e->order->is($order));

    // A second sweep in the same window doesn't ring again.
    ($this->at)(90, $order);
    Event::assertDispatchedTimes(OrderAcceptanceEscalated::class, 1);

    expect(($this->at)(120, $order)->escalation_level)->toBe(2);
    Event::assertDispatched(OrderAcceptanceEscalated::class, fn ($e) => $e->level === 2);

    $order = ($this->at)(180, $order);
    expect($order->status)->toBe(OrderStatus::PendingAcceptance)
        ->and($order->branch_id)->toBe($this->kit->south->id)
        ->and($order->original_branch_id)->toBe($this->kit->north->id)
        ->and($order->reroute_count)->toBe(1)
        ->and($order->escalation_level)->toBe(0)
        ->and($order->pending_since->greaterThan($placedAt))->toBeTrue();
    Event::assertDispatched(OrderRerouted::class, fn ($e) => $e->fromBranchId === $this->kit->north->id);

    expect($order->events()->pluck('type')->all())->toBe(['status', 'status', 'escalated', 'escalated', 'rerouted']);
});

it('cancels with an apology voucher when no sister branch can take it', function () {
    $order = ($this->place)();

    $order = ($this->at)(180, $order);
    expect($order->branch_id)->toBe($this->kit->south->id);

    // South doesn't accept either; north was already tried.
    $order = ($this->at)(180, $order);
    expect($order->status)->toBe(OrderStatus::CancelledByBranch)
        ->and($order->cancel_reason)->toBe('not_accepted');

    $voucher = Coupon::query()->where('customer_id', $order->customer_id)->sole();
    expect($voucher->reason)->toBe('apology')
        ->and($voucher->value)->toBe(15)
        ->and($voucher->brand_id)->toBe($this->kit->brand->id)
        ->and($voucher->code)->toStartWith('SORRY-')
        ->and($order->events()->get()->last()?->meta)->toMatchArray(['coupon_code' => $voucher->code, 'percent' => 15]);
});

it('tells the customer the restaurant missed the order, not refused it, and shows the voucher', function () {
    $this->kit->setting('order.reroute_unaccepted', false);
    $order = ($this->at)(180, ($this->place)());
    $voucher = Coupon::query()->where('customer_id', $order->customer_id)->sole();

    $this->getJson('/api/v1/track/'.$order->code.'?k='.$order->tracking_token)
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled_by_branch')
        ->assertJsonPath('data.status_label', 'The restaurant couldn’t confirm it in time')
        ->assertJsonPath('data.timeline.2.label', 'The restaurant couldn’t confirm it in time')
        ->assertJsonPath('data.apology.code', $voucher->code)
        ->assertJsonPath('data.apology.percent', 15);

    $this->actingAsApp($this->kit->customer, 'customer')
        ->withHeader('Accept-Language', 'ar')
        ->getJson('/api/v1/orders/'.$order->code)
        ->assertJsonPath('data.status_label', 'لم يتمكّن المطعم من تأكيد الطلب في الوقت المحدد');
});

it('still says a cancelled order the restaurant chose to cancel was cancelled by it', function () {
    $order = ($this->place)();
    $order->forceFill(['status' => OrderStatus::CancelledByBranch, 'cancel_reason' => 'out_of_stock'])->save();

    $this->getJson('/api/v1/track/'.$order->code.'?k='.$order->tracking_token)
        ->assertJsonPath('data.status_label', 'Cancelled by the restaurant')
        ->assertJsonPath('data.apology', null);
});

it('skips sister branches that can’t make the order', function () {
    BranchProduct::query()->create(['branch_id' => $this->kit->south->id, 'product_id' => $this->kit->fries->id, 'is_available' => false]);
    $order = ($this->place)();

    expect(($this->at)(180, $order)->status)->toBe(OrderStatus::CancelledByBranch);
});

it('cancels straight away when rerouting is switched off, and sends no voucher at 0%', function () {
    $this->kit->setting('order.reroute_unaccepted', false);
    $this->kit->setting('order.apology_coupon_percent', 0);
    $order = ($this->place)();

    expect(($this->at)(180, $order)->status)->toBe(OrderStatus::CancelledByBranch)
        ->and(Coupon::query()->count())->toBe(0);
});

it('follows each brand’s own timeline', function () {
    $this->kit->setting('order.acceptance_timeout_seconds', 20);
    $this->kit->setting('order.reroute_after_seconds', 90);
    $order = ($this->place)();

    expect(($this->at)(20, $order)->escalation_level)->toBe(1)
        ->and(($this->at)(90, $order)->branch_id)->toBe($this->kit->south->id);
});

it('leaves accepted orders alone', function () {
    $order = ($this->place)();
    $this->actingAsApp($this->kit->northStaff, 'restaurant')->postJson("/api/v1/orders/{$order->code}/status", ['status' => 'accepted']);

    $order = ($this->at)(600, $order);
    expect($order->status)->toBe(OrderStatus::Accepted)->and($order->escalation_level)->toBe(0);
});

it('runs from the scheduler command', function () {
    $order = ($this->place)();
    $this->travelTo($order->pending_since->addSeconds(61));

    $this->artisan('orders:watch-acceptance')->expectsOutput('Escalated 1, rerouted 0, cancelled 0.')->assertSuccessful();
    expect($order->refresh()->escalation_level)->toBe(1);
});

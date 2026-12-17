<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Notifications\Fakes\FakeWhatsApp;
use Tests\Feature\Notifications\Fakes\RecordingPush;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-20 15:00:00');
    $this->kit = OrderKit::build();
    $this->push = RecordingPush::install($this->app);
    $this->wa = FakeWhatsApp::install($this->app);
    $this->machine = app(OrderStateMachine::class);

    $this->kit->customer->forceFill(['locale' => 'en'])->save();
    $this->phone = Device::query()->create([
        'user_id' => $this->kit->customer->id, 'fcm_token' => 'customer-phone', 'platform' => 'android', 'app' => 'customer', 'locale' => 'ar',
    ]);

    $this->place = function (): Order {
        $code = $this->actingAsApp($this->kit->customer, 'customer')
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/orders', $this->kit->delivery())
            ->assertCreated()->json('data.code');

        return Order::query()->where('code', $code)->sole();
    };
    $this->staff = fn () => Actor::staff($this->kit->northStaff);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('tells the customer their order was accepted, with the ETA, by push (payload contract)', function () {
    $order = ($this->place)();
    expect($this->push->ofType('order.status'))->toBe([]);

    $this->machine->transition($order, OrderStatus::Accepted, ($this->staff)());

    $pushes = $this->push->ofType('order.status');
    expect($pushes)->toHaveCount(1);
    $message = $pushes[0]['message'];
    $order->refresh();
    $eta = $order->promised_at?->setTimezone($this->kit->north->timezone)->format('H:i');

    expect($pushes[0]['tokens'])->toBe(['customer-phone'])
        ->and($message->data)->toBe([
            'type' => 'order.status',
            'order_id' => (string) $order->id,
            'order_code' => $order->code,
            'status' => 'accepted',
            'link' => '/orders/'.$order->code,
        ])
        ->and($message->link)->toBe('/orders/'.$order->code)
        ->and($message->collapseKey)->toBe('order-'.$order->code)
        // The device is set to Arabic: the push reads Arabic.
        ->and($message->notification?->title)->toBe('تم تأكيد طلبك #'.$order->code)
        ->and($message->notification?->body)->toContain((string) $eta);

    $rows = NotificationLog::query()->where('order_id', $order->id)->orderBy('id')->get();
    expect($rows->pluck('channel.value')->all())->toBe(['in_app', 'push', 'whatsapp', 'email'])
        ->and($rows->pluck('status.value')->all())->toBe(['sent', 'sent', 'skipped', 'skipped'])
        ->and($rows->every(fn (NotificationLog $r) => $r->event === 'order.accepted' && $r->cost_minor === 0))->toBeTrue();
});

it('follows a delivery to the door: on the way, arrived, delivered', function () {
    $order = $this->kit->deliveryOrder($this->kit->north, overrides: ['status' => 'picked_up', 'tracking_token' => Order::newTrackingToken(), 'promised_at' => CarbonImmutable::now()->addMinutes(20)]);

    $this->machine->transition($order, OrderStatus::OnTheWay, Actor::system());
    $this->machine->transition($order, OrderStatus::Arrived, Actor::system());
    $this->machine->transition($order, OrderStatus::Delivered, Actor::system());

    expect(collect($this->push->ofType('order.status'))->map(fn ($p) => $p['message']->data['status'])->all())
        ->toBe(['on_the_way', 'arrived', 'delivered'])
        ->and(NotificationLog::query()->where('order_id', $order->id)->where('channel', 'push')->orderBy('id')->pluck('event')->all())
        ->toBe(['order.on_the_way', 'order.arrived', 'order.delivered']);
});

it('tells a pickup customer when the order is ready, not when it is collected', function () {
    $order = $this->kit->order($this->kit->north, ['type' => 'pickup', 'status' => 'preparing', 'accepted_at' => CarbonImmutable::now()]);

    $this->machine->transition($order, OrderStatus::Ready, ($this->staff)());
    $this->machine->transition($order, OrderStatus::Delivered, ($this->staff)());

    $pushes = $this->push->ofType('order.status');
    expect($pushes)->toHaveCount(1)
        ->and($pushes[0]['message']->data['status'])->toBe('ready')
        ->and($pushes[0]['message']->notification?->title)->toBe('طلبك جاهز للاستلام');
});

it('tells the customer about a branch cancellation but not their own', function () {
    $mine = ($this->place)();
    $this->actingAsApp($this->kit->customer, 'customer')->postJson("/api/v1/orders/{$mine->code}/cancel")->assertOk();
    expect($this->push->ofType('order.status'))->toBe([]);

    $theirs = ($this->place)();
    $this->machine->transition($theirs, OrderStatus::Rejected, ($this->staff)());

    $pushes = $this->push->ofType('order.status');
    expect($pushes)->toHaveCount(1)
        ->and($pushes[0]['message']->data['status'])->toBe('rejected')
        ->and($pushes[0]['message']->notification?->title)->toBe('أُلغي طلبك #'.$theirs->code);
});

it('says nothing out of the app for kitchen steps', function () {
    $order = ($this->place)();
    $this->machine->transition($order, OrderStatus::Accepted, ($this->staff)());
    $this->push->sent = [];

    $this->machine->transition($order, OrderStatus::Preparing, ($this->staff)());
    $this->machine->transition($order, OrderStatus::Ready, ($this->staff)());

    expect($this->push->ofType('order.status'))->toBe([])
        ->and(NotificationLog::query()->where('order_id', $order->id)->whereIn('event', ['order.preparing', 'order.ready'])->exists())->toBeFalse();
});

it('shows a reroute live in the app only', function () {
    $order = ($this->place)();

    $this->machine->reroute($order, $this->kit->south, 12, 30, Actor::system());

    $rows = NotificationLog::query()->where('order_id', $order->id)->where('event', 'order.rerouted')->orderBy('id')->get();
    expect($rows->map(fn ($r) => $r->channel->value.':'.$r->status->value)->all())
        ->toBe(['in_app:sent', 'push:skipped', 'whatsapp:skipped', 'email:skipped'])
        ->and($rows->pluck('reason')->filter()->unique()->values()->all())->toBe(['in_app_sufficient'])
        ->and($this->push->ofType('order.status'))->toBe([]);
});

it('sends the tracking link on WhatsApp inside the free window', function () {
    $this->phone->delete();
    $this->wa->openWindow($this->kit->customer->phone);
    $order = ($this->place)();

    $this->machine->transition($order, OrderStatus::Accepted, ($this->staff)());

    expect($this->wa->sent)->toHaveCount(1)
        ->and($this->wa->sent[0]['kind'])->toBe('text')
        ->and($this->wa->sent[0]['to'])->toBe($this->kit->customer->phone)
        ->and($this->wa->sent[0]['body'])->toContain('Order #'.$order->code.' confirmed')
        ->and($this->wa->sent[0]['body'])->toContain((string) $order->refresh()->trackingUrl());

    $wa = NotificationLog::query()->where('order_id', $order->id)->where('channel', 'whatsapp')->sole();
    expect($wa->category?->value)->toBe('service')->and($wa->cost_minor)->toBe(0);
});

it('honours the customer’s order-update preferences', function () {
    Customer::for($this->kit->customer)->forceFill(['push_opt_in' => false])->save();
    $this->wa->openWindow($this->kit->customer->phone);
    $order = ($this->place)();

    $this->machine->transition($order, OrderStatus::Accepted, ($this->staff)());

    expect($this->push->ofType('order.status'))->toBe([])
        ->and(NotificationLog::query()->where('order_id', $order->id)->where('channel', 'push')->value('reason'))->toBe('opted_out')
        ->and($this->wa->sent)->toHaveCount(1);
});

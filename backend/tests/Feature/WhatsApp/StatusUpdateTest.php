<?php

use App\Domain\Notifications\Enums\DeliveryStatus;
use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\WhatsApp\WhatsAppKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'whatsapp.cloud.app_secret' => WhatsAppKit::SECRET,
        'whatsapp.cloud.phone_number_id' => WhatsAppKit::PHONE_NUMBER_ID,
        'whatsapp.currency' => 'SAR',
        'whatsapp.rates' => ['service' => 0, 'utility' => 4, 'authentication' => 4, 'marketing' => 17],
    ]);
    $this->app->instance(WhatsAppGateway::class, new WhatsAppKit);
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));

    $this->log = NotificationLog::create([
        'event' => 'order.out_for_delivery',
        'channel' => NotificationChannel::WhatsApp,
        'category' => MessageCategory::Utility,
        'status' => DeliveryStatus::Sent,
        'recipient' => '+966501234567',
        'template' => 'order_update',
        'provider_message_id' => 'wamid.HBgLOTY2',
        'cost_minor' => 4,
        'currency' => 'SAR',
    ]);
});

function waPricing(bool $billable, string $category, string $type = 'regular'): array
{
    return ['pricing' => ['billable' => $billable, 'pricing_model' => 'PMP', 'category' => $category, 'type' => $type]];
}

it('moves a log through sent, delivered and read with Meta\'s timestamps', function () {
    $t = now()->getTimestamp();

    WhatsAppKit::post(WhatsAppKit::statusPayload('wamid.HBgLOTY2', 'sent', $t, waPricing(true, 'utility')))->assertOk();
    WhatsAppKit::post(WhatsAppKit::statusPayload('wamid.HBgLOTY2', 'delivered', $t + 5, waPricing(true, 'utility')))->assertOk();
    WhatsAppKit::post(WhatsAppKit::statusPayload('wamid.HBgLOTY2', 'read', $t + 60))->assertOk();

    $log = $this->log->refresh();
    expect($log->status)->toBe(DeliveryStatus::Read)
        ->and($log->sent_at?->getTimestamp())->toBe($t)
        ->and($log->delivered_at?->getTimestamp())->toBe($t + 5)
        ->and($log->read_at?->getTimestamp())->toBe($t + 60)
        ->and($log->cost_minor)->toBe(4)
        ->and($log->currency)->toBe('SAR')
        ->and($log->meta['pricing']['category'])->toBe('utility');
});

it('never moves a status backwards when receipts arrive out of order or twice', function () {
    $t = now()->getTimestamp();

    WhatsAppKit::post(WhatsAppKit::statusPayload('wamid.HBgLOTY2', 'read', $t + 60))->assertOk();
    WhatsAppKit::post(WhatsAppKit::statusPayload('wamid.HBgLOTY2', 'delivered', $t + 5))->assertOk();
    WhatsAppKit::post(WhatsAppKit::statusPayload('wamid.HBgLOTY2', 'read', $t + 60))->assertOk();

    $log = $this->log->refresh();
    expect($log->status)->toBe(DeliveryStatus::Read)
        ->and($log->read_at?->getTimestamp())->toBe($t + 60)
        ->and($log->delivered_at?->getTimestamp())->toBe($t + 60);
});

it('costs nothing inside the free service window or a free entry point', function (array $pricing) {
    WhatsAppKit::post(WhatsAppKit::statusPayload('wamid.HBgLOTY2', 'delivered', now()->getTimestamp(), $pricing))->assertOk();

    expect($this->log->refresh()->cost_minor)->toBe(0);
})->with([
    'not billable' => [waPricing(false, 'utility')],
    'free customer service' => [waPricing(true, 'utility', 'free_customer_service')],
    'free entry point' => [waPricing(false, 'referral_conversion', 'free_entry_point')],
    'service' => [waPricing(true, 'service')],
]);

it('prices billable messages at the configured rate for their category', function (string $category, int $cost) {
    WhatsAppKit::post(WhatsAppKit::statusPayload('wamid.HBgLOTY2', 'sent', now()->getTimestamp(), waPricing(true, $category)))->assertOk();

    expect($this->log->refresh()->cost_minor)->toBe($cost);
})->with([['marketing', 17], ['marketing_lite', 17], ['utility', 4], ['authentication', 4], ['authentication-international', 4]]);

it('records failures with Meta\'s reason and code', function () {
    WhatsAppKit::post(WhatsAppKit::statusPayload('wamid.HBgLOTY2', 'failed', now()->getTimestamp(), [
        'errors' => [[
            'code' => 131047,
            'title' => 'Re-engagement message',
            'message' => 'Re-engagement message',
            'error_data' => ['details' => 'Message failed to send because more than 24 hours have passed since the customer last replied to this number.'],
        ]],
    ]))->assertOk();

    $log = $this->log->refresh();
    expect($log->status)->toBe(DeliveryStatus::Failed)
        ->and($log->failed_at)->not->toBeNull()
        ->and($log->reason)->toStartWith('Message failed to send because more than 24 hours')
        ->and($log->meta['error_code'])->toBe(131047);

    // A late "delivered" receipt does not resurrect it.
    WhatsAppKit::post(WhatsAppKit::statusPayload('wamid.HBgLOTY2', 'delivered', now()->getTimestamp()))->assertOk();
    expect($this->log->refresh()->status)->toBe(DeliveryStatus::Failed);
});

it('ignores receipts for messages it did not log', function () {
    WhatsAppKit::post(WhatsAppKit::statusPayload('wamid.unknown', 'read', now()->getTimestamp()))->assertOk();

    expect($this->log->refresh()->status)->toBe(DeliveryStatus::Sent)
        ->and(NotificationLog::count())->toBe(1);
});

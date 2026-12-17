<?php

use App\Domain\Notifications\WhatsApp\CloudWhatsAppGateway;
use App\Domain\Notifications\WhatsApp\LogWhatsAppGateway;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    config([
        'whatsapp.driver' => 'cloud',
        'whatsapp.cloud.graph_url' => 'https://graph.facebook.com',
        'whatsapp.cloud.api_version' => 'v23.0',
        'whatsapp.cloud.phone_number_id' => '1098765432',
        'whatsapp.cloud.access_token' => 'EAAG-test-token',
    ]);
});

const MESSAGES_URL = 'https://graph.facebook.com/v23.0/1098765432/messages';

function sentOk(): array
{
    return ['messaging_product' => 'whatsapp', 'contacts' => [['input' => '966501234567', 'wa_id' => '966501234567']], 'messages' => [['id' => 'wamid.HBgLOTY2NTAx']]];
}

it('binds the gateway by driver', function () {
    expect(app(WhatsAppGateway::class))->toBeInstanceOf(CloudWhatsAppGateway::class);

    config(['whatsapp.driver' => 'log']);
    expect(app(WhatsAppGateway::class))->toBeInstanceOf(LogWhatsAppGateway::class);

    config(['whatsapp.driver' => 'carrier-pigeon']);
    expect(fn () => app(WhatsAppGateway::class))->toThrow(InvalidArgumentException::class);
});

it('sends a text with the bearer token in the Cloud API shape', function () {
    Http::fake([MESSAGES_URL => Http::response(sentOk())]);

    $result = app(WhatsAppGateway::class)->sendText('+966501234567', 'Your order is on its way', true);

    expect($result->ok)->toBeTrue()->and($result->messageId)->toBe('wamid.HBgLOTY2NTAx');
    Http::assertSent(fn (Request $request) => $request->url() === MESSAGES_URL
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer EAAG-test-token')
        && $request->data() === [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => '966501234567',
            'type' => 'text',
            'text' => ['body' => 'Your order is on its way', 'preview_url' => true],
        ]);
});

it('sends a template with body values first, then extra components', function () {
    Http::fake([MESSAGES_URL => Http::response(sentOk())]);

    app(WhatsAppGateway::class)->sendTemplate('+966501234567', 'order_update', 'ar', ['سارة', 'A-1042'], [
        ['type' => 'button', 'sub_type' => 'url', 'index' => 0, 'parameters' => [['type' => 'text', 'text' => 'A-1042?k=abc']]],
    ]);

    Http::assertSent(fn (Request $request) => $request['type'] === 'template' && $request['template'] === [
        'name' => 'order_update',
        'language' => ['code' => 'ar'],
        'components' => [
            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => 'سارة'], ['type' => 'text', 'text' => 'A-1042']]],
            ['type' => 'button', 'sub_type' => 'url', 'index' => 0, 'parameters' => [['type' => 'text', 'text' => 'A-1042?k=abc']]],
        ],
    ]);
});

it('sends a template without parameters without a components key', function () {
    Http::fake([MESSAGES_URL => Http::response(sentOk())]);

    app(WhatsAppGateway::class)->sendTemplate('+966501234567', 'hello_world', 'en_US');

    Http::assertSent(fn (Request $request) => $request['template'] === ['name' => 'hello_world', 'language' => ['code' => 'en_US']]);
});

it('sends interactive messages as given', function () {
    Http::fake([MESSAGES_URL => Http::response(sentOk())]);
    $interactive = ['type' => 'cta_url', 'body' => ['text' => 'Order'], 'action' => ['name' => 'cta_url', 'parameters' => ['display_text' => 'Go', 'url' => 'https://example.com']]];

    app(WhatsAppGateway::class)->sendInteractive('+966501234567', $interactive);

    Http::assertSent(fn (Request $request) => $request['type'] === 'interactive' && $request['interactive'] === $interactive);
});

it('maps Meta errors to a failed result with the code', function () {
    Http::fake([MESSAGES_URL => Http::response(['error' => [
        'message' => '(#131047) Re-engagement message',
        'type' => 'OAuthException',
        'code' => 131047,
        'error_data' => ['messaging_product' => 'whatsapp', 'details' => 'Message failed to send because more than 24 hours have passed since the customer last replied to this number.'],
        'fbtrace_id' => 'Az8or2yhqkZfEZ-_4Qn_Bam',
    ]], 400)]);

    $result = app(WhatsAppGateway::class)->sendText('+966501234567', 'Hi');

    expect($result->ok)->toBeFalse()
        ->and($result->messageId)->toBeNull()
        ->and($result->errorCode)->toBe(131047)
        ->and($result->error)->toBe('(#131047) Re-engagement message: Message failed to send because more than 24 hours have passed since the customer last replied to this number.');
});

it('fails cleanly on HTTP errors without a body, timeouts and missing credentials', function () {
    Http::fake([MESSAGES_URL => Http::response('Bad gateway', 502)]);
    $result = app(WhatsAppGateway::class)->sendText('+966501234567', 'Hi');
    expect($result->ok)->toBeFalse()->and($result->error)->toBe('WhatsApp Cloud API answered HTTP 502.')->and($result->errorCode)->toBeNull();

    Http::fake([MESSAGES_URL => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);
    $result = app(WhatsAppGateway::class)->sendText('+966501234567', 'Hi');
    expect($result->ok)->toBeFalse()->and($result->error)->toContain('unreachable');

    config(['whatsapp.cloud.access_token' => null]);
    $result = app(WhatsAppGateway::class)->sendText('+966501234567', 'Hi');
    expect($result->ok)->toBeFalse()->and($result->error)->toContain('not configured');
});

it('logs instead of sending with the log driver', function () {
    config(['whatsapp.driver' => 'log']);
    Http::fake();
    Log::spy();

    $result = app(WhatsAppGateway::class)->sendText('+966501234567', 'Hello');

    expect($result->ok)->toBeTrue()->and($result->messageId)->toStartWith('wamid.log.');
    Http::assertNothingSent();
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => $message === 'WhatsApp text to +966501234567' && $context['content']['body'] === 'Hello');
});

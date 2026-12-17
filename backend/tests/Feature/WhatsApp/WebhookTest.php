<?php

use App\Domain\Notifications\WhatsApp\Models\WhatsAppContact;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\WhatsApp\WhatsAppKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesSeeder)->run();
    config([
        'whatsapp.cloud.app_secret' => WhatsAppKit::SECRET,
        'whatsapp.cloud.verify_token' => 'verify-me',
        'whatsapp.cloud.phone_number_id' => WhatsAppKit::PHONE_NUMBER_ID,
    ]);
    $this->wa = new WhatsAppKit;
    $this->app->instance(WhatsAppGateway::class, $this->wa);
});

it('answers Meta\'s subscription handshake with the challenge', function () {
    $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=1158201444')
        ->assertOk()
        ->assertSeeText('1158201444')
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
});

it('refuses the handshake with a wrong token, wrong mode or no token configured', function (string $query, ?string $configured) {
    config(['whatsapp.cloud.verify_token' => $configured]);

    $this->get('/webhooks/whatsapp?'.$query)->assertForbidden();
})->with([
    'wrong token' => ['hub.mode=subscribe&hub.verify_token=nope&hub.challenge=1', 'verify-me'],
    'wrong mode' => ['hub.mode=unsubscribe&hub.verify_token=verify-me&hub.challenge=1', 'verify-me'],
    'no challenge' => ['hub.mode=subscribe&hub.verify_token=verify-me', 'verify-me'],
    'not configured' => ['hub.mode=subscribe&hub.verify_token=&hub.challenge=1', null],
]);

it('accepts a body signed with the app secret and answers 200 at once', function () {
    WhatsAppKit::post(WhatsAppKit::textPayload('Hi'))
        ->assertOk()
        ->assertJson(['received' => true]);

    expect(WhatsAppContact::where('phone', '+966501234567')->exists())->toBeTrue();
});

it('rejects unsigned, wrongly signed and tampered bodies with 403', function () {
    $body = (string) json_encode(WhatsAppKit::textPayload('Hi'));
    $post = fn (array $headers, string $content) => $this->call('POST', '/webhooks/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', ...$headers,
    ], $content);

    $post([], $body)->assertForbidden();
    $post(['HTTP_X_HUB_SIGNATURE_256' => WhatsAppKit::sign($body, 'another-secret')], $body)->assertForbidden();
    $post(['HTTP_X_HUB_SIGNATURE_256' => hash_hmac('sha256', $body, WhatsAppKit::SECRET)], $body)->assertForbidden();
    $post(['HTTP_X_HUB_SIGNATURE_256' => WhatsAppKit::sign($body)], str_replace('Hi', 'Yo', $body))->assertForbidden();

    expect(WhatsAppContact::count())->toBe(0)
        ->and($this->wa->sent)->toBe([]);
});

it('rejects every POST while no app secret is configured', function () {
    config(['whatsapp.cloud.app_secret' => null]);

    $body = (string) json_encode(WhatsAppKit::textPayload('Hi'));
    $this->call('POST', '/webhooks/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, ''),
    ], $body)->assertForbidden();
});

it('needs no session or CSRF token', function () {
    WhatsAppKit::post(WhatsAppKit::textPayload('Hi'))->assertOk()->assertCookieMissing('XSRF-TOKEN');
});

it('ignores other objects and other phone numbers of the same Meta app', function () {
    WhatsAppKit::post(['object' => 'page', 'entry' => []])->assertOk();

    $payload = WhatsAppKit::textPayload('Hi');
    $payload['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] = '5550000';
    WhatsAppKit::post($payload)->assertOk();

    expect(WhatsAppContact::count())->toBe(0)
        ->and($this->wa->sent)->toBe([]);
});

it('answers 400 to a signed body that is not JSON', function () {
    $body = 'not json';
    $this->call('POST', '/webhooks/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => WhatsAppKit::sign($body),
    ], $body)->assertStatus(400);
});

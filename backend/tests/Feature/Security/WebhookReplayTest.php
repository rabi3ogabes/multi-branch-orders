<?php

use App\Domain\Notifications\WhatsApp\Jobs\ProcessWhatsAppWebhook;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\Feature\WhatsApp\WhatsAppKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesSeeder)->run();
    config([
        'whatsapp.cloud.app_secret' => WhatsAppKit::SECRET,
        'whatsapp.cloud.phone_number_id' => WhatsAppKit::PHONE_NUMBER_ID,
    ]);
    $this->app->instance(WhatsAppGateway::class, new WhatsAppKit);
});

it('acknowledges a replayed delivery without queueing it twice', function () {
    Queue::fake();
    $payload = WhatsAppKit::textPayload('Hi');

    WhatsAppKit::post($payload)->assertOk()->assertJsonMissingPath('duplicate');
    WhatsAppKit::post($payload)->assertOk()->assertJsonPath('duplicate', true);
    WhatsAppKit::post(WhatsAppKit::textPayload('Another'))->assertOk()->assertJsonMissingPath('duplicate');

    Queue::assertPushed(ProcessWhatsAppWebhook::class, 2);
});

it('queues the same body again once the replay window has passed', function () {
    Queue::fake();
    $payload = WhatsAppKit::textPayload('Hi');

    WhatsAppKit::post($payload)->assertOk();
    $this->travel(25)->hours();
    WhatsAppKit::post($payload)->assertOk()->assertJsonMissingPath('duplicate');

    Queue::assertPushed(ProcessWhatsAppWebhook::class, 2);
});

it('has no inbound webhook route without a signature check', function () {
    // Every POST under /webhooks must be handled by a controller audited for
    // signature checks. A new provider webhook has to be added here on purpose.
    $audited = ['webhooks/whatsapp' => 'App\Http\Controllers\Webhooks\WhatsAppWebhookController@receive'];

    $webhooks = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'webhooks') && in_array('POST', $route->methods(), true))
        ->mapWithKeys(fn ($route) => [$route->uri() => $route->getActionName()])
        ->all();

    expect($webhooks)->toBe($audited);
});

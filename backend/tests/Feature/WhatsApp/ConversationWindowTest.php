<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Notifications\WhatsApp\ConversationWindow;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppContact;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppInboundMessage;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\WhatsApp\WhatsAppKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesSeeder)->run();
    config(['whatsapp.cloud.app_secret' => WhatsAppKit::SECRET, 'whatsapp.cloud.phone_number_id' => WhatsAppKit::PHONE_NUMBER_ID]);
    $this->wa = new WhatsAppKit;
    $this->app->instance(WhatsAppGateway::class, $this->wa);
    $company = Company::factory()->create();
    Brand::factory()->for($company)->count(2)->create();

    $this->window = app(ConversationWindow::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
});

it('records the contact and opens a 24-hour window on an inbound message', function () {
    expect($this->window->isOpen('+966501234567'))->toBeFalse()
        ->and($this->window->openUntil('+966501234567'))->toBeNull();

    WhatsAppKit::post(WhatsAppKit::textPayload('Hello there', name: 'Sara A.'))->assertOk();

    $contact = WhatsAppContact::sole();
    expect($contact->phone)->toBe('+966501234567')
        ->and($contact->wa_id)->toBe('966501234567')
        ->and($contact->profile_name)->toBe('Sara A.')
        ->and($contact->locale)->toBe('en')
        ->and($contact->last_inbound_at->toIso8601String())->toBe('2026-12-20T12:00:00+00:00')
        ->and($contact->ctwa_entry_at)->toBeNull()
        ->and($this->window->isOpen('+966501234567'))->toBeTrue()
        ->and($this->window->openUntil('+966501234567')?->toIso8601String())->toBe('2026-12-21T12:00:00+00:00')
        ->and(WhatsAppInboundMessage::sole()->body)->toBe('Hello there');

    $this->travel(23)->hours();
    expect($this->window->isOpen('+966501234567'))->toBeTrue();

    $this->travel(61)->minutes();
    expect($this->window->isOpen('+966501234567'))->toBeFalse()
        ->and($this->window->openUntil('+966501234567'))->toBeNull();
});

it('keeps a click-to-WhatsApp ad entry open for 72 hours', function () {
    WhatsAppKit::post(WhatsAppKit::messagePayload([
        'type' => 'text',
        'text' => ['body' => 'Is this still available?'],
        'referral' => ['source_type' => 'ad', 'source_id' => '120200000', 'ctwa_clid' => 'ARAkLkA8', 'headline' => 'Burger week'],
    ]))->assertOk();

    $contact = WhatsAppContact::sole();
    expect($contact->ctwa_entry_at?->toIso8601String())->toBe('2026-12-20T12:00:00+00:00')
        ->and($this->window->openUntil('+966501234567')?->toIso8601String())->toBe('2026-12-23T12:00:00+00:00')
        ->and(WhatsAppInboundMessage::sole()->meta['referral']['ctwa_clid'])->toBe('ARAkLkA8');

    $this->travel(71)->hours();
    expect($this->window->isOpen('+966501234567'))->toBeTrue();

    $this->travel(2)->hours();
    expect($this->window->isOpen('+966501234567'))->toBeFalse();
});

it('extends the window with each new message but never moves it back for a late retry', function () {
    WhatsAppKit::post(WhatsAppKit::textPayload('Hi'))->assertOk();

    $this->travel(10)->hours();
    WhatsAppKit::post(WhatsAppKit::textPayload('Are you open?'))->assertOk();
    expect($this->window->openUntil('+966501234567')?->toIso8601String())->toBe('2026-12-21T22:00:00+00:00');

    // A delayed delivery of an older message.
    WhatsAppKit::post(WhatsAppKit::messagePayload([
        'type' => 'text', 'text' => ['body' => 'old'], 'timestamp' => (string) now()->subHours(9)->getTimestamp(),
    ]))->assertOk();
    expect($this->window->openUntil('+966501234567')?->toIso8601String())->toBe('2026-12-21T22:00:00+00:00');
});

it('handles a retried delivery once', function () {
    $payload = WhatsAppKit::textPayload('Hi');

    WhatsAppKit::post($payload)->assertOk();
    WhatsAppKit::post($payload)->assertOk();
    WhatsAppKit::post($payload)->assertOk();

    expect(WhatsAppInboundMessage::count())->toBe(1)
        ->and(WhatsAppContact::count())->toBe(1)
        ->and($this->wa->sent)->toHaveCount(1);
});

it('links the contact to the account with that phone', function () {
    $user = User::factory()->create(['phone' => '+966501234567']);

    WhatsAppKit::post(WhatsAppKit::textPayload('Hi'))->assertOk();

    expect(WhatsAppContact::sole()->user_id)->toBe($user->id);
});

it('lets the router message anyone who has not opted out', function () {
    expect($this->window->canMessage('+966509999999'))->toBeTrue();

    WhatsAppContact::create(['phone' => '+966509999999', 'wa_id' => '966509999999', 'opted_out_at' => now()]);

    expect($this->window->canMessage('+966509999999'))->toBeFalse();
});

<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Customer;
use App\Domain\Notifications\WhatsApp\ConversationWindow;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppContact;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\WhatsApp\WhatsAppKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesSeeder)->run();
    config(['whatsapp.cloud.app_secret' => WhatsAppKit::SECRET, 'whatsapp.cloud.phone_number_id' => WhatsAppKit::PHONE_NUMBER_ID]);
    $this->wa = new WhatsAppKit;
    $this->app->instance(WhatsAppGateway::class, $this->wa);
    Brand::factory()->for(Company::factory())->count(2)->create();

    $this->user = User::factory()->create(['phone' => '+966501234567']);
    $this->customer = Customer::for($this->user);
    $this->customer->forceFill(['wa_opt_in' => true])->save();
});

it('opts out on STOP in either language, confirming once in that language', function (string $stop, string $locale) {
    WhatsAppKit::post(WhatsAppKit::textPayload($stop))->assertOk();

    $contact = WhatsAppContact::sole();
    expect($contact->opted_out_at)->not->toBeNull()
        ->and($this->customer->refresh()->wa_opt_in)->toBeFalse()
        ->and(app(ConversationWindow::class)->canMessage('+966501234567'))->toBeFalse()
        ->and($this->wa->sent)->toHaveCount(1)
        ->and($this->wa->last()['type'])->toBe('text')
        ->and($this->wa->last()['content']['body'])->toBe(__('whatsapp.opt_out', [], $locale));

    // Saying it again changes nothing and sends nothing.
    WhatsAppKit::post(WhatsAppKit::textPayload($stop))->assertOk();
    expect($this->wa->sent)->toHaveCount(1);
})->with([
    ['STOP', 'en'],
    ['  stop ', 'en'],
    ['Unsubscribe', 'en'],
    ['إيقاف', 'ar'],
    ['ايقاف.', 'ar'],
]);

it('sends opted-out numbers nothing, not even the menu', function () {
    WhatsAppKit::post(WhatsAppKit::textPayload('STOP'))->assertOk();
    WhatsAppKit::post(WhatsAppKit::textPayload('Hi'))->assertOk();
    WhatsAppKit::post(WhatsAppKit::replyPayload('brand:anything', 'Anything'))->assertOk();

    expect($this->wa->sent)->toHaveCount(1);
});

it('re-subscribes on START or ابدأ', function (string $start, string $locale) {
    WhatsAppKit::post(WhatsAppKit::textPayload('STOP'))->assertOk();
    WhatsAppKit::post(WhatsAppKit::textPayload($start))->assertOk();

    expect(WhatsAppContact::sole()->opted_out_at)->toBeNull()
        ->and($this->customer->refresh()->wa_opt_in)->toBeTrue()
        ->and(app(ConversationWindow::class)->canMessage('+966501234567'))->toBeTrue()
        ->and($this->wa->last()['content']['body'])->toBe(__('whatsapp.opt_in', [], $locale));

    WhatsAppKit::post(WhatsAppKit::textPayload('hi'))->assertOk();
    expect($this->wa->last()['type'])->toBe('interactive');
})->with([['START', 'en'], ['ابدأ', 'ar']]);

it('does not mistake a sentence containing stop for the keyword', function () {
    WhatsAppKit::post(WhatsAppKit::textPayload('please stop by later'))->assertOk();

    expect(WhatsAppContact::sole()->opted_out_at)->toBeNull();
});

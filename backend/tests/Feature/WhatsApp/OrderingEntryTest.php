<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Notifications\Enums\DeliveryStatus;
use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\WhatsApp\EntryLinks;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppContact;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppLinkToken;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\WhatsApp\WhatsAppKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesSeeder)->run();
    config([
        'app.url' => 'https://order.example.com',
        'whatsapp.cloud.app_secret' => WhatsAppKit::SECRET,
        'whatsapp.cloud.phone_number_id' => WhatsAppKit::PHONE_NUMBER_ID,
        'whatsapp.default_locale' => 'ar',
    ]);
    $this->wa = new WhatsAppKit;
    $this->app->instance(WhatsAppGateway::class, $this->wa);

    $this->company = Company::factory()->create();
    $this->burger = Brand::factory()->for($this->company)->create(['slug' => 'burger-house', 'name_en' => 'Burger House', 'name_ar' => 'بيت البرجر', 'sort' => 1]);
    $this->shawarma = Brand::factory()->for($this->company)->create(['slug' => 'shawarma-co', 'name_en' => 'Shawarma Co', 'name_ar' => 'شاورما كو', 'sort' => 2]);
    Brand::factory()->for($this->company)->create(['slug' => 'closed-brand', 'is_active' => false]);
    Brand::factory()->for(Company::factory())->create(['slug' => 'other-company']);
});

it('answers "Hi" with the brands as reply buttons, in English', function () {
    WhatsAppKit::post(WhatsAppKit::textPayload('Hi'))->assertOk();

    $reply = $this->wa->last();
    expect($reply['to'])->toBe('+966501234567')
        ->and($reply['type'])->toBe('interactive')
        ->and($reply['content']['type'])->toBe('button')
        ->and($reply['content']['body']['text'])->toStartWith('Welcome, Sara!')
        ->and($reply['content']['action']['buttons'])->toBe([
            ['type' => 'reply', 'reply' => ['id' => 'brand:burger-house', 'title' => 'Burger House']],
            ['type' => 'reply', 'reply' => ['id' => 'brand:shawarma-co', 'title' => 'Shawarma Co']],
        ]);

    expect(WhatsAppContact::sole()->last_menu_at)->not->toBeNull();
});

it('answers "مرحبا" in Arabic with the Arabic brand names', function () {
    WhatsAppKit::post(WhatsAppKit::textPayload('مرحبا', name: null))->assertOk();

    $reply = $this->wa->last()['content'];
    expect($reply['body']['text'])->toStartWith('أهلاً بك!')
        ->and($reply['footer']['text'])->toBe(__('whatsapp.menu.footer', [], 'ar'))
        ->and(array_column(array_column($reply['action']['buttons'], 'reply'), 'title'))->toBe(['بيت البرجر', 'شاورما كو']);
});

it('falls back to the default language when the text has no letters', function () {
    config(['whatsapp.default_locale' => 'en']);

    WhatsAppKit::post(WhatsAppKit::textPayload('👋'))->assertOk();

    expect($this->wa->last()['content']['body']['text'])->toStartWith('Welcome, Sara!');
});

it('switches to a list message for more than three brands, ten rows at most', function () {
    Brand::factory()->for($this->company)->count(10)->create(['sort' => 5, 'tagline_en' => 'Fresh every day']);

    WhatsAppKit::post(WhatsAppKit::textPayload('hello'))->assertOk();

    $reply = $this->wa->last()['content'];
    expect($reply['type'])->toBe('list')
        ->and($reply['action']['button'])->toBe('Choose a restaurant')
        ->and($reply['action']['sections'])->toHaveCount(1)
        ->and($reply['action']['sections'][0]['rows'])->toHaveCount(10)
        ->and($reply['action']['sections'][0]['rows'][0])->toBe(['id' => 'brand:burger-house', 'title' => 'Burger House'])
        ->and($reply['action']['sections'][0]['rows'][2]['description'])->toBe('Fresh every day');
});

it('sends a single-use ordering link when a brand is picked, creating the customer', function () {
    WhatsAppKit::post(WhatsAppKit::textPayload('Hi'))->assertOk();
    WhatsAppKit::post(WhatsAppKit::replyPayload('brand:shawarma-co', 'Shawarma Co'))->assertOk();

    $reply = $this->wa->last();
    expect($reply['content']['type'])->toBe('cta_url')
        ->and($reply['content']['action']['name'])->toBe('cta_url')
        ->and($reply['content']['action']['parameters']['display_text'])->toBe('Start my order')
        ->and($reply['content']['body']['text'])->toContain('Shawarma Co')->toContain('30 minutes');

    $url = $this->wa->lastLink();
    expect($url)->toMatch('#^https://order\.example\.com/wa/[A-Za-z0-9]{48}\?b=shawarma-co$#');

    $token = (string) str($url)->after('/wa/')->before('?');
    $link = WhatsAppLinkToken::sole();
    expect($link->token_hash)->toBe(hash('sha256', $token))
        ->and($link->token_hash)->not->toContain($token)
        ->and($link->phone)->toBe('+966501234567')
        ->and($link->brand_id)->toBe($this->shawarma->id)
        ->and($link->expires_at->diffInMinutes(now()->addMinutes(30)))->toBeLessThan(1);

    $user = User::where('phone', '+966501234567')->sole();
    expect($user->name)->toBe('Sara')
        ->and($user->locale)->toBe('en')
        ->and($user->hasRole('customer'))->toBeTrue()
        ->and($link->user_id)->toBe($user->id)
        ->and(WhatsAppContact::sole()->user_id)->toBe($user->id);
});

it('goes straight to the link when a per-brand QR code\'s prefilled text names the brand', function () {
    $text = EntryLinks::prefilledText($this->burger, 'ar');
    expect($text)->toBe('مرحبا، أريد أن أطلب #b:burger-house');

    WhatsAppKit::post(WhatsAppKit::textPayload($text))->assertOk();

    expect($this->wa->sent)->toHaveCount(1)
        ->and($this->wa->last()['content']['type'])->toBe('cta_url')
        ->and($this->wa->last()['content']['body']['text'])->toContain('بيت البرجر')
        ->and($this->wa->lastLink())->toEndWith('?b=burger-house');
});

it('builds wa.me links for QR codes from the display number', function () {
    config(['whatsapp.display_number' => '+966 50 000 0000']);

    expect(EntryLinks::url($this->burger, 'en'))
        ->toBe('https://wa.me/966500000000?text='.rawurlencode('Hi! I’d like to order #b:burger-house'));

    config(['whatsapp.display_number' => null]);
    expect(EntryLinks::url())->toBeNull();
});

it('shows the menu for an unknown or inactive brand tag', function () {
    WhatsAppKit::post(WhatsAppKit::textPayload('Hi #b:closed-brand'))->assertOk();
    expect($this->wa->last()['content']['type'])->toBe('button');

    WhatsAppKit::post(WhatsAppKit::replyPayload('brand:other-company', 'Other'))->assertOk();
    expect($this->wa->last()['content']['type'])->toBe('button');
});

it('skips the menu when the company has a single brand', function () {
    $this->shawarma->update(['is_active' => false]);

    WhatsAppKit::post(WhatsAppKit::textPayload('Hi'))->assertOk();

    expect($this->wa->last()['content']['type'])->toBe('cta_url')
        ->and($this->wa->lastLink())->toEndWith('?b=burger-house');
});

it('says so politely when no brand is taking orders', function () {
    Brand::query()->update(['is_active' => false]);

    WhatsAppKit::post(WhatsAppKit::textPayload('Hi'))->assertOk();

    expect($this->wa->last()['type'])->toBe('text')
        ->and($this->wa->last()['content']['body'])->toBe(__('whatsapp.closed', [], 'en'));
});

it('answers any first message, but does not repeat the menu to chatter', function () {
    WhatsAppKit::post(WhatsAppKit::textPayload('Do you deliver to Malqa?'))->assertOk();
    expect($this->wa->sent)->toHaveCount(1);

    WhatsAppKit::post(WhatsAppKit::textPayload('thanks'))->assertOk();
    expect($this->wa->sent)->toHaveCount(1);

    // A greeting always gets it.
    WhatsAppKit::post(WhatsAppKit::textPayload('hi again'))->assertOk();
    expect($this->wa->sent)->toHaveCount(2);

    $this->travel(11)->minutes();
    WhatsAppKit::post(WhatsAppKit::textPayload('thanks'))->assertOk();
    expect($this->wa->sent)->toHaveCount(3);
});

it('logs every reply as a free service message', function () {
    WhatsAppKit::post(WhatsAppKit::textPayload('Hi'))->assertOk();
    WhatsAppKit::post(WhatsAppKit::replyPayload('brand:burger-house', 'Burger House'))->assertOk();

    $logs = NotificationLog::orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs->pluck('event')->all())->toBe(['whatsapp.ordering_menu', 'whatsapp.ordering_link'])
        ->and($logs->every(fn (NotificationLog $log) => $log->channel === NotificationChannel::WhatsApp
            && $log->category === MessageCategory::Service
            && $log->status === DeliveryStatus::Sent
            && $log->cost_minor === 0
            && $log->recipient === '+966501234567'
            && $log->company_id === $this->company->id))->toBeTrue()
        ->and($logs[1]->provider_message_id)->toBe($this->wa->last()['id'])
        ->and($logs[1]->user_id)->toBe(User::where('phone', '+966501234567')->value('id'));
});

it('sends no link to a switched-off account', function () {
    User::factory()->create(['phone' => '+966501234567', 'is_active' => false]);

    WhatsAppKit::post(WhatsAppKit::replyPayload('brand:burger-house', 'Burger House'))->assertOk();

    expect($this->wa->sent)->toBe([])
        ->and(WhatsAppLinkToken::count())->toBe(0);
});

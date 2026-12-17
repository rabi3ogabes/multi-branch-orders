<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\Device;
use App\Domain\Identity\Otp\OtpChannel;
use App\Domain\Identity\Otp\OtpSender;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppContact;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\WhatsApp\WhatsAppKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesSeeder)->run();
    config(['whatsapp.cloud.app_secret' => WhatsAppKit::SECRET, 'whatsapp.cloud.phone_number_id' => WhatsAppKit::PHONE_NUMBER_ID]);
    $this->wa = new WhatsAppKit;
    $this->app->instance(WhatsAppGateway::class, $this->wa);

    $company = Company::factory()->create();
    $this->brand = Brand::factory()->for($company)->create(['slug' => 'burger-house']);
    Brand::factory()->for($company)->create();
});

/** Asks for a link on WhatsApp and returns its token. */
function whatsappLinkToken(string $reply = 'brand:burger-house', string $waId = '966501234567'): string
{
    WhatsAppKit::post(WhatsAppKit::replyPayload($reply, 'Burger House', $waId))->assertOk();

    return (string) str(test()->wa->lastLink())->after('/wa/')->before('?');
}

it('trades the token for a customer session and sends the app to the brand', function () {
    $token = whatsappLinkToken();

    $response = $this->postJson('/api/v1/auth/whatsapp-link', [
        'token' => $token,
        'device_name' => 'Chrome on Android',
        'fcm_token' => 'fcm-web-1',
        'platform' => 'web',
    ])->assertOk()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.is_new', true)
        ->assertJsonPath('data.redirect', '/b/burger-house')
        ->assertJsonPath('data.user.phone', '+966501234567')
        ->assertJsonPath('data.user.name', 'Sara')
        ->assertJsonPath('data.user.roles', ['customer'])
        ->assertJsonPath('data.user.wa_opt_in', true);

    $user = User::where('phone', '+966501234567')->sole();
    expect($user->phone_verified_at)->not->toBeNull()
        ->and($user->last_login_at)->not->toBeNull()
        ->and(Customer::where('user_id', $user->id)->value('wa_opt_in'))->toBeTrue()
        ->and(Device::where('user_id', $user->id)->where('fcm_token', 'fcm-web-1')->where('app', 'customer')->exists())->toBeTrue();

    $this->withToken($response->json('data.token'))->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.phone', '+966501234567');
    expect($user->tokens()->sole()->abilities)->toBe(['app:customer']);
});

it('answers with exactly the OTP verify shape, plus redirect', function () {
    $sender = new class implements OtpSender
    {
        public string $code = '';

        public function send(string $phone, string $code, OtpChannel $channel, string $locale): void
        {
            $this->code = $code;
        }
    };
    $this->app->instance(OtpSender::class, $sender);
    RateLimiter::clear('otp');

    $this->postJson('/api/v1/auth/otp/request', ['phone' => '+966507777777', 'app' => 'customer'])->assertAccepted();
    $otp = $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => '+966507777777', 'code' => $sender->code, 'app' => 'customer', 'device_name' => 'Pixel',
    ])->assertOk()->json();

    $link = $this->postJson('/api/v1/auth/whatsapp-link', ['token' => whatsappLinkToken(), 'device_name' => 'Pixel'])
        ->assertOk()->json();

    $keys = fn (array $data): array => collect($data)->except('redirect')->map(fn ($v) => is_array($v) ? array_keys($v) : gettype($v))->all();

    expect(array_keys($link))->toBe(array_keys($otp))
        ->and(array_keys($link['data']))->toBe([...array_keys($otp['data']), 'redirect'])
        ->and($keys($link['data']))->toBe($keys($otp['data']));
});

it('sends the app home when the link named no brand or the brand closed since', function () {
    $token = whatsappLinkToken();
    $this->brand->update(['is_active' => false]);

    $this->postJson('/api/v1/auth/whatsapp-link', ['token' => $token, 'device_name' => 'Pixel'])
        ->assertOk()
        ->assertJsonPath('data.redirect', '/');
});

it('works once', function () {
    $token = whatsappLinkToken();

    $this->postJson('/api/v1/auth/whatsapp-link', ['token' => $token, 'device_name' => 'Pixel'])->assertOk();
    $this->postJson('/api/v1/auth/whatsapp-link', ['token' => $token, 'device_name' => 'Pixel'])
        ->assertStatus(410)
        ->assertJsonPath('message', __('whatsapp.link.gone'));
});

it('expires after 30 minutes', function () {
    $token = whatsappLinkToken();

    $this->travel(31)->minutes();

    $this->postJson('/api/v1/auth/whatsapp-link', ['token' => $token, 'device_name' => 'Pixel'])->assertStatus(410);
});

it('still works just before it expires and is not new for a returning customer', function () {
    $user = User::factory()->create(['phone' => '+966501234567', 'last_login_at' => now()->subWeek()]);
    $token = whatsappLinkToken();

    $this->travel(29)->minutes();

    $this->postJson('/api/v1/auth/whatsapp-link', ['token' => $token, 'device_name' => 'Pixel'])
        ->assertOk()
        ->assertJsonPath('data.is_new', false)
        ->assertJsonPath('data.user.id', $user->id);
});

it('answers 410 to unknown tokens and to links whose phone left the account', function () {
    $this->postJson('/api/v1/auth/whatsapp-link', ['token' => str_repeat('a', 48), 'device_name' => 'Pixel'])->assertStatus(410);

    $token = whatsappLinkToken();
    User::where('phone', '+966501234567')->update(['phone' => '+966508888888']);

    $this->postJson('/api/v1/auth/whatsapp-link', ['token' => $token, 'device_name' => 'Pixel'])->assertStatus(410);
});

it('answers 422 to malformed requests', function (array $body, string $field) {
    $this->postJson('/api/v1/auth/whatsapp-link', $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'no token' => [['device_name' => 'Pixel'], 'token'],
    'short token' => [['token' => 'abc', 'device_name' => 'Pixel'], 'token'],
    'odd characters' => [['token' => str_repeat('a', 40).'../../x', 'device_name' => 'Pixel'], 'token'],
    'no device' => [['token' => str_repeat('a', 48)], 'device_name'],
    'fcm without platform' => [['token' => str_repeat('a', 48), 'device_name' => 'Pixel', 'fcm_token' => 'x'], 'platform'],
]);

it('refuses a switched-off account', function () {
    $token = whatsappLinkToken();
    User::where('phone', '+966501234567')->update(['is_active' => false]);

    $this->postJson('/api/v1/auth/whatsapp-link', ['token' => $token, 'device_name' => 'Pixel'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('token');
});

it('keeps WhatsApp off for a customer who said STOP before using the link', function () {
    $token = whatsappLinkToken();
    WhatsAppKit::post(WhatsAppKit::textPayload('STOP'))->assertOk();

    $this->postJson('/api/v1/auth/whatsapp-link', ['token' => $token, 'device_name' => 'Pixel'])
        ->assertOk()
        ->assertJsonPath('data.user.wa_opt_in', false);

    expect(WhatsAppContact::sole()->opted_out_at)->not->toBeNull();
});

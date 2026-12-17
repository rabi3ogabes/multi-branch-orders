<?php

use App\Domain\Identity\Models\OtpCode;
use App\Domain\Identity\Otp\OtpChannel;
use App\Domain\Identity\Otp\OtpSender;
use App\Domain\Identity\Otp\OtpService;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesSeeder)->run();
    $this->codes = new class implements OtpSender
    {
        /** @var array<string, string> */
        public array $sent = [];

        public int $count = 0;

        public function send(string $phone, string $code, OtpChannel $channel, string $locale): void
        {
            $this->sent[$phone] = $code;
            $this->count++;
        }
    };
    $this->app->instance(OtpSender::class, $this->codes);
    RateLimiter::clear('otp');
});

function abuseRequest(string $phone = '0501234567', string $app = 'customer', string $ip = '10.0.0.1'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/v1/auth/otp/request', ['phone' => $phone, 'app' => $app]);
}

function abuseVerify(string $code, string $phone = '+966501234567', string $app = 'customer', string $ip = '10.0.0.1'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/v1/auth/otp/verify', ['phone' => $phone, 'code' => $code, 'app' => $app, 'device_name' => 'Pixel']);
}

function wrongCode(string $right): string
{
    return $right === '000000' ? '111111' : '000000';
}

it('throttles the same number written in different formats as one phone', function () {
    abuseRequest('0501234567')->assertAccepted();
    abuseRequest('+966 50 123 4567', ip: '10.0.0.2')->assertTooManyRequests();
    abuseRequest('00966501234567', ip: '10.0.0.3')->assertTooManyRequests();

    expect($this->codes->count)->toBe(1);
});

it('caps code requests per IP across many numbers', function () {
    foreach (range(0, 19) as $i) {
        abuseRequest('05012345'.str_pad((string) $i, 2, '0', STR_PAD_LEFT))->assertAccepted();
    }

    abuseRequest('0509999999')->assertTooManyRequests();
});

it('does not send a second code inside the resend cooldown, even past the HTTP limiter', function () {
    $this->travelTo(now()->startOfSecond());
    $otp = app(OtpService::class);

    $first = $otp->issue('+966501234567', OtpChannel::Sms, 'en');
    $this->travel(20)->seconds();
    $again = $otp->issue('+966501234567', OtpChannel::Sms, 'en');

    expect($this->codes->count)->toBe(1)
        ->and($first['resend_in'])->toBe(60)
        ->and($again['resend_in'])->toBe(40)
        ->and($again['expires_in'])->toBe(280)
        ->and(OtpCode::count())->toBe(1);

    $this->travel(41)->seconds();
    $otp->issue('+966501234567', OtpChannel::Sms, 'en');
    expect($this->codes->count)->toBe(2);
});

it('locks a phone after too many wrong codes across codes, then lets it in again', function () {
    config(['platform.defaults.security.otp_lock_failures' => 6, 'platform.defaults.security.otp_lock_minutes' => 30]);

    abuseRequest();
    $right = $this->codes->sent['+966501234567'];
    foreach (range(1, 5) as $_) {
        abuseVerify(wrongCode($right))->assertUnprocessable();
    }

    // A fresh code does not reset the count: the sixth wrong try locks the phone.
    $this->travel(61)->seconds();
    abuseRequest();
    $right = $this->codes->sent['+966501234567'];
    abuseVerify(wrongCode($right), ip: '10.0.0.9')
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', __('otp.locked', ['minutes' => 29]));

    // Locked: even the right code fails, and no new code goes out.
    abuseVerify($right, ip: '10.0.0.9')->assertUnprocessable();
    $this->travel(2)->minutes();
    $sent = $this->codes->count;
    abuseRequest()->assertAccepted();
    expect($this->codes->count)->toBe($sent)
        ->and(User::count())->toBe(0);

    // The lock ends with the window.
    $this->travel(30)->minutes();
    RateLimiter::clear('otp');
    abuseRequest()->assertAccepted();
    abuseVerify($this->codes->sent['+966501234567'], ip: '10.0.0.10')->assertOk();
});

it('limits code checks per phone, whatever the IP', function () {
    abuseRequest();

    foreach (range(1, 10) as $i) {
        abuseVerify('12345'.($i % 10), ip: '10.1.0.'.$i)->assertStatus(422);
    }

    abuseVerify('123450', ip: '10.1.0.99')->assertTooManyRequests();
});

it('answers a staff-app verify for an unknown number exactly like one for a registered number', function () {
    $driver = User::factory()->driver()->create(['phone' => '+966501111111']);

    abuseRequest('0501111111', 'driver')->assertAccepted();
    abuseRequest('0502222222', 'driver')->assertAccepted();
    expect(array_keys($this->codes->sent))->toBe([$driver->phone]);

    $registered = abuseVerify('999999', '+966501111111', 'driver', '10.2.0.1');
    $unknown = abuseVerify('999999', '+966502222222', 'driver', '10.2.0.2');

    expect($unknown->status())->toBe($registered->status())
        ->and($unknown->json('errors'))->toBe($registered->json('errors'))
        ->and($registered->json('errors.code.0'))->toBe(__('otp.invalid'));
});

it('answers a code request the same way for registered and unknown staff numbers', function () {
    User::factory()->driver()->create(['phone' => '+966501111111']);

    $registered = abuseRequest('0501111111', 'driver')->assertAccepted()->json('data');
    $unknown = abuseRequest('0502222222', 'driver')->assertAccepted()->json('data');

    unset($registered['phone'], $unknown['phone']);
    expect($unknown)->toBe($registered);
});

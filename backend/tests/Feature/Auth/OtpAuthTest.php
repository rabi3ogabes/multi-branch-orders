<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Device;
use App\Domain\Identity\Models\OtpCode;
use App\Domain\Identity\Otp\OtpChannel;
use App\Domain\Identity\Otp\OtpSender;
use App\Domain\Identity\Otp\PhoneNumber;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/** Captures sent codes instead of logging them. */
final class FakeOtpSender implements OtpSender
{
    /** @var array<string, string> */
    public array $sent = [];

    public bool $down = false;

    public function send(string $phone, string $code, OtpChannel $channel, string $locale): void
    {
        if ($this->down) {
            throw new RuntimeException('WhatsApp refused the message.');
        }
        $this->sent[$phone] = $code;
    }
}

beforeEach(function () {
    (new RolesSeeder)->run();
    $this->sender = new FakeOtpSender;
    $this->app->instance(OtpSender::class, $this->sender);
    RateLimiter::clear('otp');
});

function requestCode(string $phone = '0501234567', string $app = 'customer'): TestResponse
{
    return test()->postJson('/api/v1/auth/otp/request', ['phone' => $phone, 'app' => $app]);
}

function verifyCode(string $code, array $extra = []): TestResponse
{
    return test()->postJson('/api/v1/auth/otp/verify', [
        'phone' => '+966501234567',
        'code' => $code,
        'app' => 'customer',
        'device_name' => 'Pixel 9',
        ...$extra,
    ]);
}

it('normalises Saudi numbers in every common format', function (string $input) {
    expect(PhoneNumber::normalize($input))->toBe('+966501234567');
})->with(['0501234567', '501234567', '966501234567', '00966501234567', '+966 50 123 4567', '٠٥٠١٢٣٤٥٦٧']);

it('rejects nonsense phone numbers', function () {
    expect(PhoneNumber::normalize('abc'))->toBeNull()
        ->and(PhoneNumber::normalize('12'))->toBeNull();
});

it('signs up a new customer end to end and registers the device for push', function () {
    requestCode()->assertAccepted()->assertJsonPath('data.phone', '+966501234567');

    $code = $this->sender->sent['+966501234567'];
    expect(OtpCode::first()->code_hash)->not->toContain($code);

    $response = verifyCode($code, ['fcm_token' => 'fcm-abc', 'platform' => 'android', 'name' => 'Sara'])
        ->assertOk()
        ->assertJsonPath('data.is_new', true)
        ->assertJsonPath('data.user.phone', '+966501234567')
        ->assertJsonPath('data.user.roles', ['customer']);

    $user = User::where('phone', '+966501234567')->sole();
    expect($user->name)->toBe('Sara')
        ->and($user->phone_verified_at)->not->toBeNull()
        ->and(Device::where('user_id', $user->id)->where('fcm_token', 'fcm-abc')->exists())->toBeTrue();

    $this->withToken($response->json('data.token'))
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});

it('rejects a wrong code, then locks the code after too many tries', function () {
    requestCode();
    $code = $this->sender->sent['+966501234567'];
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 4) as $_) {
        verifyCode($wrong)->assertUnprocessable()->assertJsonValidationErrors('code');
    }
    verifyCode($wrong)->assertJsonPath('errors.code.0', __('otp.too_many_attempts'));

    // Even the right code is dead now.
    verifyCode($code)->assertUnprocessable();
    expect(User::count())->toBe(0);
});

it('rejects an expired code', function () {
    requestCode();
    $code = $this->sender->sent['+966501234567'];

    $this->travel(301)->seconds();

    verifyCode($code)->assertUnprocessable()->assertJsonPath('errors.code.0', __('otp.expired'));
});

it('does not accept the same code twice', function () {
    requestCode();
    $code = $this->sender->sent['+966501234567'];

    verifyCode($code)->assertOk();
    verifyCode($code)->assertUnprocessable();
});

it('retires the previous code when a new one is requested', function () {
    requestCode();
    $first = $this->sender->sent['+966501234567'];
    $this->travel(61)->seconds();
    requestCode();
    $second = $this->sender->sent['+966501234567'];

    if ($first !== $second) {
        verifyCode($first)->assertUnprocessable();
    }
    verifyCode($second)->assertOk();
});

it('throttles code requests per phone', function () {
    requestCode()->assertAccepted();
    requestCode()->assertTooManyRequests();
});

it('tells a customer their code could not be sent, and sends a new one when they ask again', function () {
    $this->sender->down = true;
    requestCode()->assertUnprocessable()->assertJsonPath('errors.phone.0', __('otp.not_sent'));
    expect(OtpCode::whereNull('consumed_at')->exists())->toBeFalse();

    $this->sender->down = false;
    $this->travel(61)->seconds();
    requestCode()->assertAccepted();
    verifyCode($this->sender->sent['+966501234567'])->assertOk();
});

it('answers the driver app the same whether the code failed to send or the number is unknown', function () {
    User::factory()->driver()->create(['phone' => '+966501234567']);
    $this->sender->down = true;

    $registered = requestCode('0501234567', 'driver')->assertAccepted()->json('data');
    $unknown = requestCode('0509999999', 'driver')->assertAccepted()->json('data');

    expect(array_diff_key($registered, ['phone' => 1]))->toBe(array_diff_key($unknown, ['phone' => 1]))
        ->and(verifyCode('000000', ['app' => 'driver'])->json('errors'))
        ->toBe(verifyCode('000000', ['app' => 'driver', 'phone' => '+966509999999'])->json('errors'));
});

it('answers in Arabic when the app asks for Arabic', function () {
    requestCode();

    verifyCode('000001', [])->assertUnprocessable();
    $this->withHeader('Accept-Language', 'ar');
    verifyCode('000002')->assertJsonPath('errors.code.0', 'الرمز غير صحيح. تحقق من الرسالة وحاول مرة أخرى.');
});

it('lets only invited drivers into the driver app, without revealing who is registered', function () {
    requestCode('0509999999', 'driver')->assertAccepted();
    expect($this->sender->sent)->toBe([]);

    $driver = User::factory()->driver()->create(['phone' => '+966501234567']);
    $this->travel(61)->seconds();
    requestCode('0501234567', 'driver')->assertAccepted();

    $token = verifyCode($this->sender->sent['+966501234567'], ['app' => 'driver'])
        ->assertOk()
        ->assertJsonPath('data.user.id', $driver->id)
        ->json('data.token');

    expect(User::find($driver->id)->tokens()->first()->abilities)->toBe(['app:driver']);
});

it('refuses customers who try to use the restaurant app', function () {
    User::factory()->customer()->create(['phone' => '+966501234567']);
    requestCode('0501234567', 'restaurant')->assertAccepted();

    expect($this->sender->sent)->toBe([]);
});

it('signs out one device and stops its pushes', function () {
    $user = User::factory()->customer()->create();
    $token = $user->createToken('Pixel', ['app:customer']);
    Device::create(['user_id' => $user->id, 'token_id' => $token->accessToken->id, 'fcm_token' => 'fcm-1', 'platform' => 'android', 'app' => 'customer']);

    $this->withToken($token->plainTextToken)->postJson('/api/v1/auth/logout')->assertNoContent();

    expect($user->tokens()->count())->toBe(0)
        ->and(Device::count())->toBe(0);
});

it('registers, moves and removes push devices', function () {
    $first = User::factory()->customer()->create();
    $second = User::factory()->customer()->create();

    $this->actingAs($first, 'sanctum')
        ->postJson('/api/v1/devices', ['fcm_token' => 'shared-phone', 'platform' => 'ios', 'app' => 'customer'])
        ->assertCreated();

    // Same phone, another account: the token moves, no duplicate pushes.
    $this->actingAs($second, 'sanctum')
        ->postJson('/api/v1/devices', ['fcm_token' => 'shared-phone', 'platform' => 'ios', 'app' => 'customer'])
        ->assertOk();

    expect(Device::sole()->user_id)->toBe($second->id);

    $this->actingAs($second, 'sanctum')
        ->deleteJson('/api/v1/devices', ['fcm_token' => 'shared-phone'])
        ->assertNoContent();

    expect(Device::count())->toBe(0);
});

it('needs a token for private endpoints', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->postJson('/api/v1/devices', [])->assertUnauthorized();
});

it('gives staff their branches on sign-in', function () {
    $staff = User::factory()->staff(Role::BranchStaff)->create(['phone' => '+966501234567']);
    $branch = Branch::factory()->create();
    $staff->branches()->attach($branch, ['role' => 'branch_staff']);

    requestCode('0501234567', 'restaurant');
    verifyCode($this->sender->sent['+966501234567'], ['app' => 'restaurant'])
        ->assertOk()
        ->assertJsonPath('data.user.branches.0.id', $branch->id);
});

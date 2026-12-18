<?php

use App\Domain\Ops\ConfigDoctor;
use App\Domain\Ops\Heartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** A production configuration with nothing wrong. */
function healthyProduction(): void
{
    app()->detectEnvironment(fn () => 'production');
    config([
        'app.debug' => false,
        'app.url' => 'https://orders.example.sa',
        'platform.otp.driver' => 'whatsapp',
        'platform.otp.fixed_code' => null,
        'platform.push.driver' => 'fcm',
        'platform.push.fcm.project_id' => 'orders-prod',
        'platform.push.fcm.credentials' => '/secrets/fcm.json',
        'whatsapp.driver' => 'cloud',
        'whatsapp.cloud.app_secret' => 'meta-app-secret',
        'platform.payments.card_driver' => null,
        'platform.dispatch.locator' => 'redis',
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.mailhost.sa',
        'mail.from.address' => 'orders@brand.sa',
        'queue.default' => 'redis',
        'cache.default' => 'database',
        'session.driver' => 'redis',
        'sentry.dsn' => 'https://public@sentry.example/1',
    ]);
    app(Heartbeat::class)->beat();
}

afterEach(function () {
    app()->detectEnvironment(fn () => 'testing');
});

/** @return list<string> */
function doctorErrors(): array
{
    return collect(app(ConfigDoctor::class)->diagnose())->where('level', ConfigDoctor::ERROR)->pluck('check')->values()->all();
}

it('passes a correctly configured production server', function () {
    healthyProduction();

    expect(app(ConfigDoctor::class)->diagnose())->toBe([]);
    $this->artisan('ops:doctor')->expectsOutputToContain('No problems found (production)')->assertExitCode(0);
});

it('fails on debug mode, test drivers, an inline queue and a volatile cache in production', function () {
    healthyProduction();
    config([
        'app.debug' => true,
        'platform.otp.driver' => 'log',
        'platform.push.driver' => 'log',
        'whatsapp.driver' => 'log',
        'platform.payments.card_driver' => 'sandbox',
        'mail.default' => 'log',
        'queue.default' => 'sync',
        'cache.default' => 'array',
    ]);

    expect(doctorErrors())->toEqualCanonicalizing([
        'APP_DEBUG', 'OTP_DRIVER', 'PUSH_DRIVER', 'WHATSAPP_DRIVER', 'PAYMENT_CARD_DRIVER', 'MAIL_MAILER', 'QUEUE_CONNECTION', 'CACHE_STORE',
    ]);
    $this->artisan('ops:doctor')->expectsOutputToContain('error(s)')->assertExitCode(1);
});

it('fails on a missing key, mail host or provider secret in any environment', function () {
    healthyProduction();
    app()->detectEnvironment(fn () => 'staging');
    config([
        'app.key' => '',
        'mail.mailers.smtp.host' => '',
        'whatsapp.cloud.app_secret' => '',
        'platform.push.fcm.credentials' => '',
    ]);

    expect(doctorErrors())->toEqualCanonicalizing(['APP_KEY', 'MAIL_HOST', 'WHATSAPP_APP_SECRET', 'FCM_CREDENTIALS']);
});

it('flags WhatsApp sign-in codes without WhatsApp Cloud', function () {
    healthyProduction();
    config(['whatsapp.driver' => 'log']);

    expect(doctorErrors())->toContain('OTP_DRIVER');
});

it('only warns about softer problems and still exits 0', function () {
    healthyProduction();
    config(['sentry.dsn' => null, 'app.url' => 'http://orders.example.sa', 'platform.dispatch.locator' => 'database']);
    $this->travel(10)->minutes();

    $findings = collect(app(ConfigDoctor::class)->diagnose());
    expect($findings->pluck('level')->unique()->all())->toBe([ConfigDoctor::WARNING])
        ->and($findings->pluck('check')->all())->toEqualCanonicalizing(['APP_URL', 'SENTRY_LARAVEL_DSN', 'DISPATCH_LOCATOR', 'scheduler']);
    $this->artisan('ops:doctor')->expectsOutputToContain('4 warning(s).')->assertExitCode(0);
});

it('never prints a secret value', function () {
    healthyProduction();
    config(['app.debug' => true, 'whatsapp.cloud.app_secret' => '', 'platform.push.fcm.credentials' => '']);

    $text = json_encode(app(ConfigDoctor::class)->diagnose());
    expect($text)->not->toContain('meta-app-secret')
        ->not->toContain('orders-prod')
        ->not->toContain((string) config('app.key'));
});

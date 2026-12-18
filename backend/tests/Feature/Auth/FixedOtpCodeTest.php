<?php

use App\Domain\Identity\Otp\OtpChannel;
use App\Domain\Identity\Otp\OtpResult;
use App\Domain\Identity\Otp\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['platform.otp.fixed_code' => '123456', 'platform.otp.driver' => 'log']);
});

it('uses the fixed sign-in code on a demo site', function () {
    $this->app->detectEnvironment(fn () => 'demo');

    app(OtpService::class)->issue('+97455500001', OtpChannel::Sms, 'en');

    expect(app(OtpService::class)->verify('+97455500001', '123456'))->toBe(OtpResult::Valid);
});

it('never uses the fixed code in production', function () {
    $this->app->detectEnvironment(fn () => 'production');

    app(OtpService::class)->issue('+97455500002', OtpChannel::Sms, 'en', deliver: false);

    expect(app(OtpService::class)->verify('+97455500002', '123456'))->not->toBe(OtpResult::Valid);
});

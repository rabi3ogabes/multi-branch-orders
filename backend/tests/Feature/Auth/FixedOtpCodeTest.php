<?php

use App\Domain\Identity\Otp\OtpChannel;
use App\Domain\Identity\Otp\OtpResult;
use App\Domain\Identity\Otp\OtpSender;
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

describe('a demo site whose codes go by WhatsApp', function () {
    beforeEach(function () {
        $this->app->detectEnvironment(fn () => 'demo');
        config(['platform.otp.driver' => 'whatsapp']);
        $this->sender = new class implements OtpSender
        {
            /** @var array<string, string> */
            public array $sent = [];

            public function send(string $phone, string $code, OtpChannel $channel, string $locale): void
            {
                $this->sent[$phone] = $code;
            }
        };
        $this->app->instance(OtpSender::class, $this->sender);
    });

    it('keeps the fixed code for the demo accounts and never messages their numbers', function (string $phone) {
        app(OtpService::class)->issue($phone, OtpChannel::WhatsApp, 'ar');

        expect($this->sender->sent)->toBe([])
            ->and(app(OtpService::class)->verify($phone, '123456'))->toBe(OtpResult::Valid);
    })->with(['+97455000007', '+97455000011']);

    it('gives everybody else a code of their own', function () {
        // Six numbers: one random code may well be 123456 once in a million, six never.
        $phones = array_map(fn (int $n) => '+9746600000'.$n, range(1, 6));
        foreach ($phones as $phone) {
            app(OtpService::class)->issue($phone, OtpChannel::WhatsApp, 'ar');
        }

        expect(array_keys($this->sender->sent))->toBe($phones)
            ->and(count(array_unique($this->sender->sent)))->toBeGreaterThan(1)
            ->and(app(OtpService::class)->verify($phones[0], $this->sender->sent[$phones[0]]))->toBe(OtpResult::Valid);
    });
});

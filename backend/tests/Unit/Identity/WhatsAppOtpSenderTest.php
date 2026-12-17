<?php

use App\Domain\Identity\Otp\OtpChannel;
use App\Domain\Identity\Otp\OtpSender;
use App\Domain\Identity\Otp\WhatsAppOtpSender;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use App\Domain\Notifications\WhatsApp\WhatsAppSendResult;

final class RecordingOtpGateway implements WhatsAppGateway
{
    /** @var list<array<string, mixed>> */
    public array $templates = [];

    public function __construct(private readonly WhatsAppSendResult $result) {}

    public function sendText(string $to, string $body, bool $previewUrl = false): WhatsAppSendResult
    {
        throw new LogicException('An OTP is never sent as free text.');
    }

    public function sendTemplate(string $to, string $name, string $language, array $bodyParams = [], array $components = []): WhatsAppSendResult
    {
        $this->templates[] = compact('to', 'name', 'language', 'bodyParams', 'components');

        return $this->result;
    }

    public function sendInteractive(string $to, array $interactive): WhatsAppSendResult
    {
        throw new LogicException('An OTP is never sent as an interactive message.');
    }
}

it('sends the code as an authentication template with a copy-code button', function (string $locale, string $language) {
    $gateway = new RecordingOtpGateway(WhatsAppSendResult::sent('wamid.1'));

    (new WhatsAppOtpSender($gateway, 'otp_code'))->send('+97455500001', '482913', OtpChannel::WhatsApp, $locale);

    expect($gateway->templates)->toHaveCount(1)
        ->and($gateway->templates[0])->toMatchArray([
            'to' => '+97455500001',
            'name' => 'otp_code',
            'language' => $language,
            'bodyParams' => ['482913'],
            'components' => [['type' => 'button', 'sub_type' => 'url', 'index' => 0, 'parameters' => [['type' => 'text', 'text' => '482913']]]],
        ]);
})->with([['ar', 'ar'], ['ar_QA', 'ar'], ['en', 'en']]);

it('fails loudly when WhatsApp refuses the message', function () {
    $sender = new WhatsAppOtpSender(new RecordingOtpGateway(WhatsAppSendResult::failed('Template not approved', 132001)), 'otp_code');

    $sender->send('+97455500001', '482913', OtpChannel::Sms, 'en');
})->throws(RuntimeException::class, 'Template not approved');

it('is the bound sender when OTP_DRIVER is whatsapp', function () {
    config(['platform.otp.driver' => 'whatsapp', 'whatsapp.driver' => 'log']);

    expect(app(OtpSender::class))->toBeInstanceOf(WhatsAppOtpSender::class);
});

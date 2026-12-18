<?php

namespace App\Domain\Identity\Otp;

use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use RuntimeException;

/**
 * Production driver (OTP_DRIVER=whatsapp): the code goes out as a WhatsApp
 * authentication template through the Cloud API gateway. Authentication
 * templates are delivered outside the 24-hour window, carry the code in the
 * body ({{1}}) and in the copy-code button, and are free of marketing caps.
 *
 * The template (WHATSAPP_OTP_TEMPLATE, "otp_code" by default) must be
 * approved in WhatsApp Manager in Arabic and English. An SMS request is sent
 * the same way: WhatsApp is the only channel this platform delivers.
 */
final readonly class WhatsAppOtpSender implements OtpSender
{
    public function __construct(
        private WhatsAppGateway $gateway,
        private string $template,
    ) {}

    public function send(string $phone, string $code, OtpChannel $channel, string $locale): void
    {
        $result = $this->gateway->sendTemplate(
            $phone,
            $this->template,
            str_starts_with($locale, 'ar') ? 'ar' : 'en',
            [$code],
            [['type' => 'button', 'sub_type' => 'url', 'index' => 0, 'parameters' => [['type' => 'text', 'text' => $code]]]],
        );

        if (! $result->ok) {
            throw new RuntimeException('The WhatsApp code could not be sent: '.($result->error ?? 'unknown error'));
        }
    }
}

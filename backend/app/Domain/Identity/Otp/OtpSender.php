<?php

namespace App\Domain\Identity\Otp;

/**
 * Delivers a one-time code to a phone. Drivers: log (development) and
 * whatsapp (an authentication template, production).
 */
interface OtpSender
{
    public function send(string $phone, string $code, OtpChannel $channel, string $locale): void;
}

<?php

namespace App\Domain\Identity\Otp;

/**
 * Delivers a one-time code to a phone. Drivers: log (dev) now; SMS and
 * WhatsApp authentication templates arrive with the messaging phase.
 */
interface OtpSender
{
    public function send(string $phone, string $code, OtpChannel $channel, string $locale): void;
}

<?php

namespace App\Domain\Identity\Otp;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Development driver: writes the code to the log instead of sending it.
 * Refuses to run in production so a misconfigured server never "sends"
 * real customers' codes to a log file.
 */
final class LogOtpSender implements OtpSender
{
    public function send(string $phone, string $code, OtpChannel $channel, string $locale): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The log OTP driver cannot be used in production. Set OTP_DRIVER.');
        }

        Log::info('OTP code issued', ['phone' => $phone, 'code' => $code, 'channel' => $channel->value, 'locale' => $locale]);
    }
}

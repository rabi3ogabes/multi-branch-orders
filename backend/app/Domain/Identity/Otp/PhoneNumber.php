<?php

namespace App\Domain\Identity\Otp;

/**
 * Normalises phone input to E.164 (+9665XXXXXXXX). Accepts spaces, dashes,
 * Arabic-Indic digits, a leading 00 or the local trunk 0.
 */
final class PhoneNumber
{
    public static function normalize(string $input, ?string $countryCode = null): ?string
    {
        $countryCode ??= (string) config('platform.default_country_code', '966');

        $hasPlus = str_starts_with(trim($input), '+');
        $digits = self::digits($input);

        if ($digits === '') {
            return null;
        }

        if ($hasPlus) {
            $e164 = $digits;
        } elseif (str_starts_with($digits, '00')) {
            $e164 = substr($digits, 2);
        } elseif (str_starts_with($digits, $countryCode)) {
            $e164 = $digits;
        } else {
            $e164 = $countryCode.ltrim($digits, '0');
        }

        return preg_match('/^[1-9]\d{7,14}$/', $e164) === 1 ? '+'.$e164 : null;
    }

    /** The digits typed, Arabic-Indic ones included, and nothing else. */
    public static function digits(string $input): string
    {
        return (string) preg_replace('/\D+/', '', strtr($input, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]));
    }
}

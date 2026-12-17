<?php

namespace App\Domain\Notifications\Support;

/**
 * The language a message goes out in: the device's, else the user's, else
 * the app default, limited to the platform's languages (ar, en).
 */
final class Locales
{
    public static function resolve(?string ...$candidates): string
    {
        $supported = array_map('strval', (array) config('platform.locales', ['ar', 'en']));

        foreach ([...$candidates, (string) config('app.locale'), (string) config('app.fallback_locale')] as $candidate) {
            $short = is_string($candidate) ? strtolower(substr($candidate, 0, 2)) : '';
            if (in_array($short, $supported, true)) {
                return $short;
            }
        }

        return $supported[0] ?? 'ar';
    }
}

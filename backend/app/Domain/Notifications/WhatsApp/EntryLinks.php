<?php

namespace App\Domain\Notifications\WhatsApp;

use App\Domain\Branches\Models\Brand;

/**
 * Click-to-chat links for QR codes, flyers and the web app: wa.me/{number} with a
 * prefilled greeting. A per-brand link carries "#b:{slug}" so the first reply skips the
 * brand menu and goes straight to that brand's ordering link.
 *
 * Example: https://wa.me/966500000000?text=Hi%21%20I%27d%20like%20to%20order%20%23b%3Aburger-house
 */
final class EntryLinks
{
    public static function prefilledText(?Brand $brand = null, ?string $locale = null): string
    {
        $locale = in_array($locale, ['ar', 'en'], true) ? $locale : (string) config('whatsapp.default_locale', 'ar');
        $text = __('whatsapp.prefill', [], $locale);

        return $brand === null ? $text : $text.' '.config('whatsapp.ordering.brand_tag', '#b:').$brand->slug;
    }

    /** Null until WHATSAPP_DISPLAY_NUMBER is set. */
    public static function url(?Brand $brand = null, ?string $locale = null): ?string
    {
        $number = preg_replace('/\D+/', '', (string) config('whatsapp.display_number'));
        if ($number === null || $number === '') {
            return null;
        }

        return 'https://wa.me/'.$number.'?text='.rawurlencode(self::prefilledText($brand, $locale));
    }
}

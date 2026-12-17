<?php

namespace App\Domain\Seo;

/**
 * Minor units (the API's integers) to major-unit strings for humans and for
 * schema.org offers.
 */
final class Money
{
    /** ISO 4217 currencies that don't use two decimals. */
    private const DECIMALS = [
        'BHD' => 3, 'IQD' => 3, 'JOD' => 3, 'KWD' => 3, 'LYD' => 3, 'OMR' => 3, 'TND' => 3,
        'JPY' => 0, 'KRW' => 0,
    ];

    public static function decimals(string $currency): int
    {
        return self::DECIMALS[strtoupper($currency)] ?? 2;
    }

    /** "12.50": a plain decimal string, as schema.org `price` expects. */
    public static function major(int $minor, string $currency): string
    {
        $decimals = self::decimals($currency);

        return number_format($minor / (10 ** $decimals), $decimals, '.', '');
    }

    /** "12.50 SAR" / "12.50 ر.س", with trailing ".00" dropped for whole amounts. */
    public static function display(int $minor, string $currency, string $lang): string
    {
        $decimals = self::decimals($currency);
        $amount = $minor % (10 ** $decimals) === 0
            ? number_format(intdiv($minor, 10 ** $decimals), 0, '.', ',')
            : number_format($minor / (10 ** $decimals), $decimals, '.', ',');

        $key = 'currency.'.strtoupper($currency);
        $label = Copy::t($key, $lang);
        $symbol = $label !== 'web.'.$key ? $label : strtoupper($currency);

        return $amount.' '.$symbol;
    }
}

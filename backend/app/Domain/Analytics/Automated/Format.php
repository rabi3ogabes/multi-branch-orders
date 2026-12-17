<?php

namespace App\Domain\Analytics\Automated;

/** Numbers as the automated messages write them. */
final class Format
{
    public static function money(int $minor, string $currency): string
    {
        return trim($currency.' '.number_format($minor / 100, 2, '.', ','));
    }

    public static function percent(?float $value, string $locale): string
    {
        return $value === null ? __('reports.automated.none', [], $locale) : rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.').'%';
    }

    /** Signed change in percent ("+12.5%"), "no change", or "new" when there was nothing before. */
    public static function change(int|float|null $now, int|float|null $before, string $locale): string
    {
        if ($now === null || $before === null) {
            return __('reports.automated.none', [], $locale);
        }
        if ((float) $before === 0.0) {
            return (float) $now === 0.0 ? __('reports.automated.no_change', [], $locale) : __('reports.automated.new', [], $locale);
        }

        $change = round(($now - $before) * 100 / $before, 1);
        if ($change === 0.0) {
            return __('reports.automated.no_change', [], $locale);
        }

        return ($change > 0 ? '+' : '−').rtrim(rtrim(number_format(abs($change), 1, '.', ''), '0'), '.').'%';
    }

    public static function changePercent(int|float|null $now, int|float|null $before): ?float
    {
        if ($now === null || $before === null || (float) $before === 0.0) {
            return null;
        }

        return round(($now - $before) * 100 / $before, 1);
    }

    /**
     * A link to the reports page with a filter.
     *
     * @param  array<string, string|int>  $query
     */
    public static function reportsUrl(array $query): string
    {
        return rtrim((string) config('app.url'), '/').'/admin/reports?'.http_build_query($query);
    }
}

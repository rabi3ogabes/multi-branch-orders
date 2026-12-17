<?php

namespace App\Domain\Seo;

/**
 * A brand's accent colour, made safe for inline CSS and meta tags, with a
 * readable text colour to put on it.
 */
final readonly class BrandTheme
{
    /** The platform's own accent, for pages that aren't one brand's. */
    public const DEFAULT = '#B8461B';

    public string $primary;

    public string $onPrimary;

    /**
     * @param  array<string, mixed>|null  $colors  the brand's `colors` column
     */
    public function __construct(?array $colors = null)
    {
        $primary = $colors['primary'] ?? null;
        $this->primary = is_string($primary) && preg_match('/^#(?:[0-9a-fA-F]{3}){1,2}$/', $primary) === 1
            ? strtoupper($primary)
            : self::DEFAULT;
        $this->onPrimary = self::luminance($this->primary) > 0.179 ? '#141414' : '#FFFFFF';
    }

    /** Relative luminance (WCAG) of a #rgb or #rrggbb colour. */
    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        $channels = array_map(static function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}

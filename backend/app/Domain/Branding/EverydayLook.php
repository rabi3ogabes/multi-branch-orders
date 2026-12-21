<?php

namespace App\Domain\Branding;

use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingsService;

/**
 * The colours the customer app and website wear outside events. HQ picks a
 * ready palette or its own two colours; Sufra's maroon and gold until then.
 * An event theme (AppTheme) still takes over inside its dates. Also holds
 * the app's branded touches that outlive events, such as the Sufra mark
 * drawn when a customer pulls to refresh.
 */
final class EverydayLook
{
    public const PRIMARY_KEY = 'branding.primary_color';

    public const ACCENT_KEY = 'branding.accent_color';

    /** Whether pulling to refresh shows the Sufra mark (on) or the platform spinner. */
    public const BRANDED_REFRESH_KEY = 'branding.branded_refresh';

    /** Ready palettes: key => [primary, accent]. */
    public const PALETTES = [
        'maroon_gold' => ['#8A1538', '#D4A24E'],
        'desert_rose' => ['#A4455B', '#E0B27A'],
        'pearl_teal' => ['#0F6E6E', '#E3B04B'],
        'date_palm' => ['#2F5D3A', '#C9A227'],
        'night_majlis' => ['#26304A', '#D9A441'],
        'saffron' => ['#B4532A', '#F2C46D'],
    ];

    public function __construct(private readonly SettingsService $settings) {}

    /** @return array{primary: string, accent: string} */
    public function colors(): array
    {
        return [
            'primary' => self::hex($this->settings->get(self::PRIMARY_KEY), AppTheme::DEFAULT_PRIMARY),
            'accent' => self::hex($this->settings->get(self::ACCENT_KEY), AppTheme::DEFAULT_ACCENT),
        ];
    }

    /** The palette these colours match, or 'custom'. */
    public function palette(): string
    {
        $colors = $this->colors();
        foreach (self::PALETTES as $key => [$primary, $accent]) {
            if (strcasecmp($primary, $colors['primary']) === 0 && strcasecmp($accent, $colors['accent']) === 0) {
                return $key;
            }
        }

        return 'custom';
    }

    public function save(string $primary, string $accent): void
    {
        $this->settings->set(self::PRIMARY_KEY, self::hex($primary, AppTheme::DEFAULT_PRIMARY), SettingLevel::Global);
        $this->settings->set(self::ACCENT_KEY, self::hex($accent, AppTheme::DEFAULT_ACCENT), SettingLevel::Global);
    }

    /** Back to Sufra's own maroon and gold. */
    public function reset(): void
    {
        $this->settings->forget(self::PRIMARY_KEY, SettingLevel::Global);
        $this->settings->forget(self::ACCENT_KEY, SettingLevel::Global);
    }

    /** Pull to refresh draws the Sufra mark; on until HQ turns it off. */
    public function brandedRefresh(): bool
    {
        $value = $this->settings->get(self::BRANDED_REFRESH_KEY);

        return $value === null ? true : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public function setBrandedRefresh(bool $on): void
    {
        $this->settings->set(self::BRANDED_REFRESH_KEY, $on, SettingLevel::Global);
    }

    /** A fingerprint that changes whenever the look does (page caches). */
    public function version(): string
    {
        return implode('', $this->colors());
    }

    /** @return array<string, string> */
    public static function paletteOptions(): array
    {
        $options = [];
        foreach (array_keys(self::PALETTES) as $key) {
            $options[$key] = __("branding.look.palettes.{$key}");
        }

        return $options + ['custom' => __('branding.look.palettes.custom')];
    }

    public static function hex(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? strtoupper($value) : $fallback;
    }
}

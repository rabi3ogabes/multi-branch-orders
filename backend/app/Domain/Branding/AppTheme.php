<?php

namespace App\Domain\Branding;

use App\Domain\Shared\Concerns\HasLocalizedFields;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * An event theme: the store's colours, banner and app icon for a window of
 * dates. When windows overlap, the shorter (more specific) one wins, so a
 * Garangao night shows over the month of Ramadan.
 *
 * @property int $id
 * @property ThemePreset $preset
 * @property string $name_en
 * @property string $name_ar
 * @property string|null $headline_en
 * @property string|null $headline_ar
 * @property string $primary_color
 * @property string $accent_color
 * @property AppIcon $icon
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property bool $is_active
 * @property CarbonImmutable|null $updated_at
 */
class AppTheme extends Model
{
    use HasLocalizedFields;

    /** Sufra's own look, worn when no event is on. */
    public const DEFAULT_PRIMARY = '#8A1538';

    public const DEFAULT_ACCENT = '#D4A24E';

    protected $fillable = [
        'preset', 'name_en', 'name_ar', 'headline_en', 'headline_ar',
        'primary_color', 'accent_color', 'icon', 'starts_at', 'ends_at', 'is_active',
    ];

    protected $attributes = ['is_active' => true, 'icon' => 'default'];

    protected function casts(): array
    {
        return [
            'preset' => ThemePreset::class,
            'icon' => AppIcon::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'is_active' => 'boolean',
        ];
    }

    /** The theme on right now, if any. */
    public static function current(?CarbonImmutable $at = null): ?self
    {
        $at ??= CarbonImmutable::now();

        return self::query()
            ->where('is_active', true)
            ->where('starts_at', '<=', $at)
            ->where('ends_at', '>', $at)
            ->get()
            ->sortBy(fn (self $t) => [$t->ends_at->getTimestamp() - $t->starts_at->getTimestamp(), -$t->id])
            ->first();
    }

    /** @param Builder<self> $query */
    public function scopeOverlapping(Builder $query, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    public function isLive(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->is_active && $this->starts_at->lessThanOrEqualTo($at) && $this->ends_at->greaterThan($at);
    }

    /**
     * What the apps and the website need, in [$lang]; the Sufra default
     * when [$theme] is null.
     *
     * @return array{key: string, name: string|null, headline: string|null, colors: array{primary: string, accent: string}, icon: string, ends_at: string|null, branded_refresh: bool}
     */
    public static function payload(?self $theme, ?string $lang = null): array
    {
        if ($theme === null) {
            return [
                'key' => 'default',
                'name' => null,
                'headline' => null,
                'colors' => app(EverydayLook::class)->colors(),
                'icon' => AppIcon::Default->value,
                'ends_at' => null,
                'branded_refresh' => app(EverydayLook::class)->brandedRefresh(),
            ];
        }

        return [
            'key' => $theme->preset->value.'-'.$theme->id,
            'name' => $theme->localized('name', $lang) ?: null,
            'headline' => $theme->localized('headline', $lang) ?: null,
            'colors' => ['primary' => $theme->primary_color, 'accent' => $theme->accent_color],
            'icon' => $theme->icon->value,
            'ends_at' => $theme->ends_at->toIso8601String(),
            'branded_refresh' => app(EverydayLook::class)->brandedRefresh(),
        ];
    }

    /**
     * Creates every occasion of the coming twelve months that isn't planned
     * yet, with its preset look. Returns how many were added.
     */
    public static function planYear(?CarbonImmutable $from = null): int
    {
        $from ??= CarbonImmutable::now();
        $added = 0;
        foreach (ThemePreset::cases() as $preset) {
            $window = $preset->nextWindow($from);
            if ($window === null || $window[0]->greaterThan($from->addYear())) {
                continue;
            }
            $taken = self::query()->where('preset', $preset->value)->overlapping($window[0], $window[1])->exists();
            if ($taken) {
                continue;
            }
            self::create([...$preset->look(), 'preset' => $preset->value, 'starts_at' => $window[0]->utc(), 'ends_at' => $window[1]->utc()]);
            $added++;
        }

        return $added;
    }
}

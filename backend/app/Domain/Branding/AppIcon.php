<?php

namespace App\Domain\Branding;

/**
 * The customer app's launcher icons. Each one ships inside the Android app
 * (an activity alias); a theme only chooses which one is shown.
 */
enum AppIcon: string
{
    case Default = 'default';
    case NationalDay = 'national_day';
    case Ramadan = 'ramadan';
    case Eid = 'eid';

    public function label(): string
    {
        return match ($this) {
            self::Default => 'Sufra (maroon)',
            self::NationalDay => 'National Day (maroon and white)',
            self::Ramadan => 'Ramadan (night blue and gold)',
            self::Eid => 'Eid (emerald and gold)',
        };
    }

    /** Preview image for the admin, under public/. */
    public function preview(): string
    {
        return 'brand/icons/'.$this->value.'.png';
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $icon) => [$icon->value => $icon->label()])->all();
    }
}

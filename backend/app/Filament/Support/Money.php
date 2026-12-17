<?php

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;

/**
 * Prices are stored as integer minor units (halalas). Admins type and read
 * them as normal amounts (29.50).
 */
final class Money
{
    public static function input(string $name): TextInput
    {
        return TextInput::make($name)
            ->numeric()
            ->minValue(0)
            ->step('0.01')
            ->prefix((string) config('platform.currency'))
            ->formatStateUsing(fn (mixed $state): ?string => $state === null || $state === '' ? null : number_format(((int) $state) / 100, 2, '.', ''))
            ->dehydrateStateUsing(fn (mixed $state): ?int => $state === null || $state === '' ? null : (int) round(((float) $state) * 100));
    }

    public static function format(mixed $minor): string
    {
        return $minor === null ? '—' : config('platform.currency').' '.number_format(((int) $minor) / 100, 2);
    }

    /** Minor units in a given currency (a company's own). */
    public static function formatIn(mixed $minor, ?string $currency): string
    {
        return $minor === null ? '—' : ($currency ?: config('platform.currency')).' '.number_format(((int) $minor) / 100, 2);
    }
}

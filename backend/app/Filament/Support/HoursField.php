<?php

namespace App\Filament\Support;

use App\Domain\Branches\Support\OpeningHours;
use Closure;
use Filament\Forms\Components\TextInput;

/**
 * Opening hours as readable text: "12:00-15:00, 18:00-01:00". Empty = closed.
 * Stored as [["12:00","15:00"],["18:00","01:00"]].
 */
final class HoursField
{
    public static function make(string $path, string $label): TextInput
    {
        return TextInput::make($path)
            ->label($label)
            ->placeholder(__('admin_catalog.branches.hours.closed'))
            ->helperText(null)
            ->formatStateUsing(fn (mixed $state): string => self::toText($state))
            ->dehydrateStateUsing(fn (mixed $state): array => self::parse((string) $state) ?? [])
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (self::parse((string) $value) === null) {
                    $fail(__('admin_catalog.branches.hours.invalid'));
                }
            });
    }

    public static function toText(mixed $intervals): string
    {
        if (! is_array($intervals)) {
            return is_string($intervals) ? $intervals : '';
        }

        return implode(', ', array_map(
            static fn (mixed $pair): string => is_array($pair) ? implode('-', $pair) : '',
            $intervals,
        ));
    }

    /**
     * @return list<array{0: string, 1: string}>|null null when invalid
     */
    public static function parse(string $text): ?array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        $intervals = [];
        foreach (preg_split('/\s*,\s*/', $text) ?: [] as $part) {
            if (preg_match('/^(\d{1,2}:\d{2})\s*[-–]\s*(\d{1,2}:\d{2})$/u', $part, $m) !== 1) {
                return null;
            }
            $intervals[] = [str_pad($m[1], 5, '0', STR_PAD_LEFT), str_pad($m[2], 5, '0', STR_PAD_LEFT)];
        }

        return OpeningHours::validate(['mon' => $intervals]) === [] ? $intervals : null;
    }
}

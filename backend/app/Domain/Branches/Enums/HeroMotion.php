<?php

namespace App\Domain\Branches\Enums;

use App\Domain\Branches\Models\Brand;

/**
 * The signature motion piece at the top of a brand's storefront in the
 * customer app: its own food, drawn and animated by the app. A brand with
 * none set gets the one its name and tagline suggest ({@see self::guess()}).
 */
enum HeroMotion: string
{
    /** A burger that builds itself layer by layer. */
    case Burger = 'burger';
    /** A pizza that turns in, and a slice lifted with a cheese pull. */
    case Pizza = 'pizza';
    /** Sushi slid onto a wooden board, chopsticks last. */
    case Sushi = 'sushi';
    /** A cup set on its saucer, latte art poured, steam rising. */
    case Coffee = 'coffee';
    /** A bowl filled ingredient by ingredient. */
    case Bowl = 'bowl';
    /** A silver cloche lifted from a plate. Fits any kitchen. */
    case Cloche = 'cloche';
    /** No motion piece: the cover photo alone. */
    case None = 'none';

    /**
     * Words in a brand's name or tagline (English or Arabic) that point to
     * a piece, checked in this order.
     *
     * @var array<string, list<string>>
     */
    private const array HINTS = [
        'burger' => ['burger', 'smash', 'برجر', 'برغر'],
        'pizza' => ['pizza', 'pizzeria', 'بيتزا'],
        'sushi' => ['sushi', 'maki', 'japanese', 'سوشي', 'ياباني'],
        'coffee' => ['coffee', 'café', 'cafe', 'espresso', 'latte', 'roastery', 'قهوة', 'كافيه', 'كوفي'],
        'bowl' => ['salad', 'bowl', 'poke', 'healthy', 'build it your way', 'سلطة', 'اصنع طبقك'],
    ];

    public function label(): string
    {
        return __('admin_catalog.brands.hero_motions.'.$this->value);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * The piece a brand shows: its own choice, else a guess from its name
     * and tagline, else the cloche. Null when it chose none.
     */
    public static function for(Brand $brand): ?self
    {
        $motion = $brand->hero_motion ?? self::guess($brand);

        return $motion === self::None ? null : $motion;
    }

    /** The piece a brand's name and tagline suggest, or the cloche. */
    public static function guess(Brand $brand): self
    {
        $text = mb_strtolower(implode(' ', [$brand->name_en, $brand->name_ar, $brand->tagline_en ?? '', $brand->tagline_ar ?? '']));
        foreach (self::HINTS as $value => $words) {
            foreach ($words as $word) {
                if (str_contains($text, $word)) {
                    return self::from($value);
                }
            }
        }

        return self::Cloche;
    }
}

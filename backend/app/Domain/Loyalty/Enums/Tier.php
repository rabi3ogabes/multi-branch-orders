<?php

namespace App\Domain\Loyalty\Enums;

/**
 * Loyalty tiers, lowest first. A customer's tier follows the base-rate
 * points of their delivered spend over the last 12 months (thresholds in
 * the loyalty.tier_*_points settings).
 */
enum Tier: string
{
    case Bronze = 'bronze';
    case Silver = 'silver';
    case Gold = 'gold';
    case Platinum = 'platinum';

    public function label(?string $locale = null): string
    {
        return __('loyalty.tiers.'.$this->value, [], $locale);
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Bronze => self::Silver,
            self::Silver => self::Gold,
            self::Gold => self::Platinum,
            self::Platinum => null,
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Bronze => 0,
            self::Silver => 1,
            self::Gold => 2,
            self::Platinum => 3,
        };
    }

    public static function of(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Bronze;
    }
}

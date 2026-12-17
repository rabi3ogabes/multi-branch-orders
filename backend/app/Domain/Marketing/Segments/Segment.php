<?php

namespace App\Domain\Marketing\Segments;

/**
 * Lifecycle segments from the nightly RFM run. One per customer and company,
 * decided in this order: new (one order, recent) → lost → at risk → VIP (top
 * R, F and M quintiles) → active.
 */
enum Segment: string
{
    case New = 'new';
    case Active = 'active';
    case AtRisk = 'at_risk';
    case Lost = 'lost';
    case Vip = 'vip';

    public function label(): string
    {
        return __('marketing.segments.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Active => 'success',
            self::AtRisk => 'warning',
            self::Lost => 'danger',
            self::Vip => 'primary',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}

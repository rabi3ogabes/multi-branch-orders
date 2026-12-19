<?php

namespace App\Domain\Loyalty\Badges;

/**
 * What a badge counts. Every rule counts delivered orders of the badge's
 * company, so a cancelled or refunded order never counts.
 */
enum BadgeRule: string
{
    /** Delivered orders, any brand (or the badge's brand when it has one). */
    case Orders = 'orders';

    /** Different brands ordered from. */
    case BrandsTried = 'brands_tried';

    /** Money spent on food (order subtotals), in minor units. */
    case Spend = 'spend';

    /** Orders placed late at night (22:00 to 04:00, the company's time). */
    case LateNight = 'late_night';

    /** Friends who joined with the customer's code and had an order delivered. */
    case Referrals = 'referrals';

    public function label(): string
    {
        return __('loyalty.badges.rule.'.$this->value);
    }

    /** Whether the threshold is money (shown and typed as QAR). */
    public function isMoney(): bool
    {
        return $this === self::Spend;
    }

    /** Whether a badge with this rule can be tied to one brand. */
    public function takesBrand(): bool
    {
        return $this === self::Orders || $this === self::Spend || $this === self::LateNight;
    }
}

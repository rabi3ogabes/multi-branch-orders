<?php

namespace App\Domain\Loyalty\Enums;

/**
 * Why a customer's points balance moved.
 */
enum LedgerType: string
{
    /** Points for a delivered order. */
    case Earn = 'earn';

    /** Points spent at checkout (negative). */
    case Redeem = 'redeem';

    /** The referrer's reward when a friend's first order is delivered. */
    case ReferralBonus = 'referral_bonus';

    /** The referred friend's reward for that same delivery. */
    case WelcomeBonus = 'welcome_bonus';

    /** Earned or spent points undone (cancellation, refund). */
    case Reversal = 'reversal';

    /** A manual correction by HQ. */
    case Adjustment = 'adjustment';

    /** The birthday gift (bonus points × the tier multiplier). */
    case BirthdayBonus = 'birthday_bonus';

    /** Earned points that reached their expiry date unspent (negative, oldest first). */
    case Expire = 'expire';

    public function label(?string $locale = null): string
    {
        return __('customer.ledger.'.$this->value, [], $locale);
    }
}

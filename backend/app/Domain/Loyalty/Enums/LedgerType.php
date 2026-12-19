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

    /** Points for an order at a loyalty partner (the drive-thru). */
    case PartnerEarn = 'partner_earn';

    /** Points spent at a loyalty partner's checkout (negative). */
    case PartnerRedeem = 'partner_redeem';

    /** Points swapped for a reward in the rewards wallet (negative). */
    case RewardClaim = 'reward_claim';

    /** Bonus points for earning a badge. */
    case BadgeBonus = 'badge_bonus';

    /**
     * @param  array<string, string>  $replace  e.g. the partner's name for partner rows
     */
    public function label(?string $locale = null, array $replace = []): string
    {
        return __('customer.ledger.'.$this->value, $replace, $locale);
    }
}

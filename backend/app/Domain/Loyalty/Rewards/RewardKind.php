<?php

namespace App\Domain\Loyalty\Rewards;

/**
 * What a reward gives once swapped for points. Every kind becomes a
 * personal single-use voucher, so checkout applies it like any code.
 */
enum RewardKind: string
{
    /** `value` minor units off the food. */
    case Amount = 'amount';
    /** `value` percent off the food, up to `max_discount`. */
    case Percent = 'percent';
    /** The delivery fee waived (up to `max_discount`). */
    case FreeDelivery = 'free_delivery';
    /** One `product_id` free (its base price off, on a cart that has it). */
    case FreeItem = 'free_item';

    public function label(?string $locale = null): string
    {
        return __('loyalty.rewards.kind.'.$this->value, [], $locale);
    }
}

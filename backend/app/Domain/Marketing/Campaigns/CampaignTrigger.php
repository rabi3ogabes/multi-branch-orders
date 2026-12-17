<?php

namespace App\Domain\Marketing\Campaigns;

/**
 * Every automatic campaign, plus manual broadcasts. Each trigger has one campaign per
 * company (brand_id null) that a brand may override. The keys in params() are the knobs
 * stored in the campaign's `params` JSON, with their defaults.
 */
enum CampaignTrigger: string
{
    case Welcome = 'welcome';
    case AbandonedCart = 'abandoned_cart';
    case RatingRequest = 'rating_request';
    case WinBack = 'win_back';
    case Birthday = 'birthday';
    case CrossBrand = 'cross_brand';
    case PointsExpiring = 'points_expiring';
    case IdleCapacity = 'idle_capacity';
    case Moment = 'moment';
    case Broadcast = 'broadcast';

    /**
     * Default params. Rewards are a separate CouponSpec on the campaign.
     *
     * @return array<string, mixed>
     */
    public function params(): array
    {
        return match ($this) {
            self::Welcome => ['delay_minutes' => 60],
            self::AbandonedCart => ['after_minutes' => 30],
            self::RatingRequest => ['after_minutes' => 20, 'low_stars' => 3],
            // One step per row: no order for N days → that step's reward (escalating).
            self::WinBack => ['steps' => [
                ['days' => 14, 'percent' => 10],
                ['days' => 30, 'percent' => 15],
                ['days' => 60, 'percent' => 25],
            ]],
            self::Birthday => ['send_at' => '10:00', 'bonus_points' => 200],
            self::CrossBrand => ['after_orders' => 3],
            self::PointsExpiring => ['days_before' => 7],
            self::IdleCapacity => ['load_below_percent' => 30, 'for_minutes' => 20, 'offer_minutes' => 90],
            // Schedule rules: [{kind: lunch|late_night|rainy, days: [1..7], from: 'HH:MM', to: 'HH:MM'}].
            self::Moment => ['rules' => [
                ['kind' => 'lunch', 'days' => [1, 2, 3, 4, 5, 6, 7], 'from' => '12:00', 'to' => '13:00'],
                ['kind' => 'late_night', 'days' => [4, 5], 'from' => '22:00', 'to' => '23:00'],
                ['kind' => 'rainy', 'days' => [1, 2, 3, 4, 5, 6, 7], 'from' => '11:00', 'to' => '21:00'],
            ]],
            self::Broadcast => [],
        };
    }

    /** Default hours before the same customer may get this campaign again. */
    public function defaultCooldownHours(): int
    {
        return match ($this) {
            self::Welcome, self::CrossBrand => 24 * 365 * 10, // once per customer (per brand for cross-brand)
            self::AbandonedCart => 24,
            self::RatingRequest => 0, // once per order, deduped by order
            self::WinBack => 24 * 13, // so the 14/30/60 steps can each fire once
            self::Birthday => 24 * 300,
            self::PointsExpiring => 24 * 6,
            self::IdleCapacity => 24, // max once per day per customer
            self::Moment => 24 * 3,
            self::Broadcast => 0,
        };
    }

    /**
     * Transactional-ish messages the customer expects (a rating request after their own
     * order) skip the weekly frequency cap but still respect quiet hours and opt-outs.
     */
    public function countsTowardCap(): bool
    {
        return $this !== self::RatingRequest;
    }
}

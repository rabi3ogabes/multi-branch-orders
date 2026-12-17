<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Branches\Models\Branch;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CampaignCatalog;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Coupons;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Notifications\Managers\ManagerAlerts;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\Rating;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use Illuminate\Contracts\Container\Container;

/**
 * What happens right after a customer rates an order.
 *
 * - Delighted (5★ food, and 5★ delivery when there are delivery stars) and
 *   the branch has a Google review link: the response carries `review_url`
 *   so the app can invite a public review.
 * - Disappointed (the lower of the two at or below the rating campaign's
 *   `low_stars`, default 3): the rating and its comment stay private, the
 *   branch managers get a `low_rating` alert, and the customer gets an
 *   apology voucher for the brand at once (the campaign's reward if it has
 *   one, else marketing.low_rating_coupon_percent % for
 *   marketing.low_rating_coupon_days days; 0 % sends none). A switched-off
 *   rating campaign sends no voucher; managers still hear.
 */
final class RatingFollowUp
{
    public function __construct(
        private readonly Container $app,
        private readonly Coupons $coupons,
        private readonly ManagerAlerts $alerts,
        private readonly SettingsService $settings,
    ) {}

    /**
     * @return array{review_url: string|null, apology_coupon: array{code: string, type: string, value: int, expires_at: string|null}|null}
     */
    public function handle(Rating $rating, Order $order, Customer $customer): array
    {
        $campaign = $this->app->bound(CampaignCatalog::class)
            ? $this->app->make(CampaignCatalog::class)->find(CampaignTrigger::RatingRequest, $order->company_id, $order->brand_id)
            : null;
        $lowStars = (int) ($campaign?->params['low_stars'] ?? CampaignTrigger::RatingRequest->params()['low_stars']);
        $stars = min($rating->food_stars, $rating->delivery_stars ?? $rating->food_stars);

        if ($stars >= 5) {
            $url = trim((string) Branch::withoutGlobalScopes()->whereKey($order->branch_id)->value('google_review_url'));

            return ['review_url' => $url === '' ? null : $url, 'apology_coupon' => null];
        }

        if ($stars > $lowStars) {
            return ['review_url' => null, 'apology_coupon' => null];
        }

        $this->alerts->lowRating($order, $stars, $rating->comment);

        $coupon = null;
        if ($campaign === null || $campaign->enabled) {
            $spec = $campaign->reward ?? $this->defaultApology($order);
            if ($spec !== null) {
                $coupon = $this->coupons->issuePersonal($customer, $spec, 'apology', $order->brand_id);
            }
        }

        return ['review_url' => null, 'apology_coupon' => $coupon === null ? null : self::present($coupon)];
    }

    /** @return array{code: string, type: string, value: int, expires_at: string|null} */
    public static function present(Coupon $coupon): array
    {
        return [
            'code' => $coupon->code,
            'type' => $coupon->type->value,
            'value' => $coupon->value,
            'expires_at' => $coupon->expires_at?->toIso8601ZuluString(),
        ];
    }

    private function defaultApology(Order $order): ?CouponSpec
    {
        $scope = new SettingScope($order->company_id, $order->brand_id, $order->branch_id);
        $percent = min(100, max(0, (int) $this->settings->get('marketing.low_rating_coupon_percent', $scope, 20)));
        $days = min(365, max(1, (int) $this->settings->get('marketing.low_rating_coupon_days', $scope, 14)));

        return $percent > 0 ? new CouponSpec('percent', $percent, validDays: $days) : null;
    }
}

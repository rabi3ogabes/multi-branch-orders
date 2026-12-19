<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Badges\Badge;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\LoyaltySettings;
use App\Domain\Loyalty\LoyaltyTiers;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Loyalty\PointsExpiry;
use App\Domain\Loyalty\Rewards\LoyaltyReward;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingScope;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * C8: the wallet: balance, its value, the last 50 movements, the referral
 * code, the loyalty tier and the next points to expire.
 *
 * tier: {key, name, multiplier, min_points, points, perks: [string],
 *        next: {key, name, min_points, points_needed, progress} | null}
 * expiring: {points, at} | null (the next batch, when it goes within 30 days)
 */
class LoyaltyController extends Controller
{
    private const LEDGER_SIZE = 50;

    public function __invoke(Request $request, LoyaltyTiers $tiers, PointsExpiry $expiry): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $customer = Customer::for($user);

        // The customer's company settings; a customer without one (signed up
        // through the app) uses the company of their latest order.
        $companyId = $customer->company_id ?? Order::withoutGlobalScopes()
            ->where('customer_id', $customer->id)->latest('id')->value('company_id');
        $settings = LoyaltySettings::for(new SettingScope($companyId === null ? null : (int) $companyId));
        $expiring = $expiry->next($customer);

        $ledger = LoyaltyEntry::query()
            ->where('customer_id', $customer->id)
            ->with(['order:id,code', 'partner:id,name'])
            ->orderByDesc('id')
            ->limit(self::LEDGER_SIZE)
            ->get();

        // Reward swaps note the reward as `reward:<id>`; their label names it.
        $rewardIds = $ledger->where('type', LedgerType::RewardClaim)
            ->map(fn (LoyaltyEntry $e) => (int) str_replace('reward:', '', (string) $e->note))->unique()->values();
        $rewards = $rewardIds->isEmpty() ? collect() : LoyaltyReward::query()->whereIn('id', $rewardIds)->get()->keyBy('id');
        $badgeIds = $ledger->where('type', LedgerType::BadgeBonus)
            ->map(fn (LoyaltyEntry $e) => (int) str_replace('badge:', '', (string) $e->note))->unique()->values();
        $badges = $badgeIds->isEmpty() ? collect() : Badge::query()->whereIn('id', $badgeIds)->get()->keyBy('id');

        return response()->json(['data' => [
            'balance' => $customer->points,
            'value' => $customer->points * $settings->pointValue,
            'currency' => (string) config('platform.currency'),
            'point_value' => $settings->pointValue,
            'points_per_unit' => $settings->pointsPerUnit,
            'referral' => [
                'code' => $customer->referral_code,
                'url' => rtrim((string) config('app.url'), '/').'/?ref='.$customer->referral_code,
                'referees' => Customer::query()->where('referred_by', $customer->id)->count(),
                'earned_points' => (int) LoyaltyEntry::query()
                    ->where('customer_id', $customer->id)
                    ->where('type', LedgerType::ReferralBonus)
                    ->sum('points'),
                'referrer_points' => $settings->referrerPoints,
                'referee_points' => $settings->refereePoints,
            ],
            'tier' => $tiers->present($customer, $settings),
            'expiring' => $expiring === null ? null : [
                'points' => $expiring['points'],
                'at' => $expiring['at']->toIso8601ZuluString(),
            ],
            'ledger' => $ledger->map(fn (LoyaltyEntry $e) => [
                'id' => $e->id,
                'type' => $e->type->value,
                'label' => $e->type->label(null, [
                    'partner' => $e->partner->name ?? '',
                    'reward' => $rewards->get((int) str_replace('reward:', '', (string) $e->note))?->localized('name') ?? '',
                    'badge' => $badges->get((int) str_replace('badge:', '', (string) $e->note))?->localized('name') ?? '',
                ]),
                'points' => $e->points,
                'balance_after' => $e->balance_after,
                'order_code' => $e->order?->code,
                'created_at' => $e->created_at?->toIso8601ZuluString(),
            ])->values(),
        ]]);
    }
}

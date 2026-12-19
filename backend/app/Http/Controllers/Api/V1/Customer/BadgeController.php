<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Badges\Badge;
use App\Domain\Loyalty\Badges\Badges;
use App\Domain\Loyalty\Badges\CustomerBadge;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /me/badges: every badge of the customer's company, earned or not,
 * with how far along the customer is.
 */
class BadgeController extends Controller
{
    public function __invoke(Request $request, Badges $badges): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $customer = Customer::for($user);
        $companyId = $customer->homeCompanyId();
        if ($companyId === null) {
            $only = Company::query()->limit(2)->pluck('id');
            $companyId = $only->count() === 1 ? (int) $only->first() : null;
        }
        $active = $companyId === null ? collect() : $badges->active($companyId);
        $progress = $companyId === null ? [] : $badges->progress($customer->id, $companyId, $active);
        // A badge already reached (added after the orders, or before badges
        // were on) is given now, once, with its bonus.
        $owned = CustomerBadge::query()->where('customer_id', $customer->id)->pluck('badge_id')->all();
        $reached = $active->contains(fn (Badge $b) => ! in_array($b->id, $owned, true) && ($progress[$b->id] ?? 0) >= $b->threshold);
        $awardedNow = ($reached && $companyId !== null) ? count($badges->catchUp($customer->id, $companyId)) : 0;
        $earned = CustomerBadge::query()->where('customer_id', $customer->id)->pluck('earned_at', 'badge_id');

        return response()->json(['data' => [
            'earned' => $active->filter(fn (Badge $b) => $earned->has($b->id))->count(),
            // Badges given by this call: the points balance moved too.
            'awarded_now' => $awardedNow,
            'currency' => (string) config('platform.currency'),
            'badges' => $active->map(fn (Badge $b) => [
                'id' => $b->id,
                'name' => $b->localized('name'),
                'description' => $b->localized('description') ?: null,
                'icon' => $b->icon,
                'rule' => $b->rule->value,
                'threshold' => $b->threshold,
                'progress' => min($b->threshold, $progress[$b->id] ?? 0),
                'bonus_points' => $b->bonus_points,
                'brand' => $b->brand === null ? null : ['id' => $b->brand->id, 'name' => $b->brand->localized('name')],
                'earned' => $earned->has($b->id),
                'earned_at' => $earned->has($b->id) ? $earned->get($b->id)?->toIso8601ZuluString() : null,
            ])->values(),
        ]]);
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Rewards\LoyaltyReward;
use App\Domain\Loyalty\Rewards\RewardClaim;
use App\Domain\Loyalty\Rewards\Rewards;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The rewards wallet (C8b).
 *
 * GET  me/rewards: {balance, rewards: [Reward], codes: [Code]}
 * POST me/rewards/{reward}/claim: 201 {data: Code, balance}; 422 `reward`
 *      when it is off, sold out, claimed to its limit or the points fall short.
 *
 * Reward: {id, kind, name, description, points, value, max_discount,
 *          min_subtotal, valid_days, brand: {id, name}|null,
 *          product: {id, name}|null, left: int|null, claimed: int,
 *          can_claim: bool}
 * Code:   {id, code, name, kind, points, status: available|used|expired,
 *          expires_at, claimed_at, brand_id}
 */
class RewardController extends Controller
{
    public function index(Request $request, Rewards $rewards): JsonResponse
    {
        $customer = self::customer($request);
        $companyId = self::companyId($customer);
        $catalog = $companyId === null ? collect() : $rewards->catalog($companyId);
        $mine = RewardClaim::query()->where('customer_id', $customer->id)
            ->selectRaw('reward_id, count(*) as n')->groupBy('reward_id')->pluck('n', 'reward_id');

        return response()->json(['data' => [
            'balance' => $customer->points,
            'currency' => (string) config('platform.currency'),
            'rewards' => $catalog->map(function (LoyaltyReward $r) use ($customer, $mine) {
                $claimed = (int) ($mine[$r->id] ?? 0);

                return [
                    'id' => $r->id,
                    'kind' => $r->kind->value,
                    'name' => $r->localized('name'),
                    'description' => $r->localized('description') ?: null,
                    'points' => $r->points,
                    'value' => $r->value,
                    'max_discount' => $r->max_discount,
                    'min_subtotal' => $r->min_subtotal,
                    'valid_days' => $r->valid_days,
                    'brand' => $r->brand === null ? null : ['id' => $r->brand->id, 'name' => $r->brand->localized('name')],
                    'product' => $r->product === null ? null : ['id' => $r->product->id, 'name' => $r->product->localized('name')],
                    'left' => $r->left(),
                    'claimed' => $claimed,
                    'can_claim' => $customer->points >= $r->points
                        && ($r->per_customer === null || $claimed < $r->per_customer),
                ];
            })->values(),
            'codes' => $rewards->claims($customer)->map(fn (RewardClaim $c) => self::code($c))->values(),
        ]]);
    }

    public function claim(Request $request, LoyaltyReward $reward, Rewards $rewards): JsonResponse
    {
        $customer = self::customer($request);
        abort_unless($reward->company_id === self::companyId($customer), 404);

        $claim = $rewards->claim($customer, $reward);

        return response()->json(['data' => self::code($claim), 'balance' => $customer->points], 201);
    }

    /** @return array<string, mixed> */
    private static function code(RewardClaim $claim): array
    {
        return [
            'id' => $claim->id,
            'code' => $claim->coupon->code,
            'name' => $claim->reward->localized('name'),
            'kind' => $claim->reward->kind->value,
            'points' => $claim->points,
            'status' => Rewards::status($claim->coupon),
            'expires_at' => $claim->coupon->expires_at?->toIso8601ZuluString(),
            'claimed_at' => $claim->created_at?->toIso8601ZuluString(),
            'brand_id' => $claim->coupon->brand_id,
        ];
    }

    private static function customer(Request $request): Customer
    {
        /** @var User $user */
        $user = $request->user();

        return Customer::for($user);
    }

    /** The customer's company; a new customer on a one-company platform gets that one. */
    private static function companyId(Customer $customer): ?int
    {
        $id = $customer->homeCompanyId();
        if ($id !== null) {
            return $id;
        }
        $only = Company::query()->limit(2)->pluck('id');

        return $only->count() === 1 ? (int) $only->first() : null;
    }
}

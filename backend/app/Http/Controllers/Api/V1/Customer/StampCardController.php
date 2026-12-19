<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Rewards\Rewards;
use App\Domain\Loyalty\Stamps\StampCard;
use App\Domain\Loyalty\Stamps\StampCards;
use App\Domain\Loyalty\Stamps\StampReward;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /me/stamps: the customer's stamp cards (how far along each is, what a
 * full one gives) and the codes from cards they filled.
 */
class StampCardController extends Controller
{
    public function __invoke(Request $request, StampCards $cards): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $customer = Customer::for($user);
        $companyId = $customer->homeCompanyId();
        if ($companyId === null) {
            $only = Company::query()->limit(2)->pluck('id');
            $companyId = $only->count() === 1 ? (int) $only->first() : null;
        }
        $active = $companyId === null ? collect() : $cards->active($companyId);

        return response()->json(['data' => [
            'cards' => $active->map(fn (StampCard $card) => [
                'id' => $card->id,
                'name' => $card->localized('name'),
                'description' => $card->localized('description') ?: null,
                'kind' => $card->kind->value,
                'value' => $card->value,
                'max_discount' => $card->max_discount,
                'required' => $card->stamps_required,
                'stamps' => $cards->progress($card, $customer->id),
                'filled' => $cards->filled($card, $customer->id),
                'min_subtotal' => $card->min_subtotal,
                'valid_days' => $card->valid_days,
                'brand' => $card->brand === null ? null : [
                    'id' => $card->brand->id,
                    'slug' => $card->brand->slug,
                    'name' => $card->brand->localized('name'),
                    'logo_url' => $card->brand->logo_path ? asset('storage/'.$card->brand->logo_path) : null,
                    'primary_color' => $card->brand->colors['primary'] ?? null,
                ],
                'product' => $card->product === null ? null : ['id' => $card->product->id, 'name' => $card->product->localized('name')],
            ])->values(),
            'codes' => $cards->rewards($customer)->map(fn (StampReward $r) => [
                'id' => $r->id,
                'code' => $r->coupon->code,
                'name' => $r->card->localized('name'),
                'kind' => $r->card->kind->value,
                'status' => Rewards::status($r->coupon),
                'expires_at' => $r->coupon->expires_at?->toIso8601ZuluString(),
                'earned_at' => $r->created_at?->toIso8601ZuluString(),
                'brand_id' => $r->coupon->brand_id,
            ])->values(),
        ]]);
    }
}

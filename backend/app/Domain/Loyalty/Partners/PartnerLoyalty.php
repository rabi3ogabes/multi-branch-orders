<?php

namespace App\Domain\Loyalty\Partners;

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\CustomerSignUp;
use App\Domain\Identity\Enums\Role;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\Enums\Tier;
use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\LoyaltySettings;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Loyalty\Models\LoyaltyPartner;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The points balance as a loyalty partner (the drive-thru) uses it, by the
 * customer's phone, with its own order reference:
 *
 * - balance(): what the customer holds and may spend on a subtotal.
 * - earn(): points for a completed partner order, at the partner brand's
 *   rate and the customer's tier, once per reference. A phone Sufra doesn't
 *   know yet gets an account, so the points are waiting when they sign in.
 * - redeem(): spend points at the partner's checkout, once per reference.
 * - reverse(): undo whatever a reference still holds (cancel, refund).
 *
 * Every movement goes through LoyaltyService::append on the locked
 * customer row, so the balance and its ledger never drift.
 */
final class PartnerLoyalty
{
    public function __construct(
        private readonly LoyaltyService $loyalty,
        private readonly CustomerSignUp $signUp,
    ) {}

    /**
     * @return array{member: bool, balance: int, point_value: int, min_redeem_points: int, max_redeem_points: int}
     */
    public function balance(LoyaltyPartner $partner, string $phone, ?int $subtotal): array
    {
        $customer = $this->find($phone);
        $settings = LoyaltySettings::forBrand($partner->company_id, $partner->brand_id);
        $max = 0;
        if ($customer !== null && $subtotal !== null) {
            $max = $this->loyalty->quote($customer, $partner->company_id, $partner->brand_id, $subtotal, PHP_INT_MAX)->maxPoints;
        }

        return [
            'member' => $customer !== null,
            'balance' => $customer === null ? 0 : $customer->points,
            'point_value' => $settings->pointValue,
            'min_redeem_points' => $settings->minRedeemPoints,
            'max_redeem_points' => $max,
        ];
    }

    /**
     * @return array{points: int, balance: int, repeated: bool}
     */
    public function earn(LoyaltyPartner $partner, string $phone, string $ref, int $subtotal, ?string $name): array
    {
        $settings = LoyaltySettings::forBrand($partner->company_id, $partner->brand_id);
        $customer = $this->find($phone) ?? Customer::for($this->signUp->forPhone($phone, $name));

        return DB::transaction(function () use ($partner, $ref, $subtotal, $settings, $customer) {
            $locked = $this->loyalty->lock($customer);
            $done = $this->entries($partner, $ref)->where('type', LedgerType::PartnerEarn)->first();
            if ($done !== null) {
                return ['points' => $done->points, 'balance' => $locked->points, 'repeated' => true];
            }

            $base = $settings->enabled ? $settings->pointsFor($subtotal) : 0;
            $points = intdiv($base * $settings->multiplierFor(Tier::of($locked->tier)), 100);
            $entry = $points <= 0 ? null : $this->loyalty->append(
                $locked, $partner->company_id, null, LedgerType::PartnerEarn, $points, $partner->name, $this->tag($partner, $ref),
            );

            return ['points' => $entry === null ? 0 : $entry->points, 'balance' => $locked->points, 'repeated' => false];
        });
    }

    /**
     * @return array{points: int, discount: int, balance: int, repeated: bool}
     *
     * @throws ValidationException when the customer is unknown, or the points are more than they may spend
     */
    public function redeem(LoyaltyPartner $partner, string $phone, string $ref, int $points, int $subtotal): array
    {
        $customer = $this->find($phone);
        if ($customer === null) {
            throw ValidationException::withMessages(['phone' => 'No Sufra account has this phone number.']);
        }
        $settings = LoyaltySettings::forBrand($partner->company_id, $partner->brand_id);

        return DB::transaction(function () use ($partner, $ref, $points, $subtotal, $settings, $customer) {
            $locked = $this->loyalty->lock($customer);
            $done = $this->entries($partner, $ref)->where('type', LedgerType::PartnerRedeem)->first();
            if ($done !== null) {
                $used = -$done->points;

                return ['points' => $used, 'discount' => $used * $settings->pointValue, 'balance' => $locked->points, 'repeated' => true];
            }

            $quote = $this->loyalty->quote($locked, $partner->company_id, $partner->brand_id, $subtotal, $points);
            if ($points <= 0 || $quote->appliedPoints !== $points) {
                throw ValidationException::withMessages(['points' => $quote->maxPoints === 0
                    ? 'This customer can\'t use points on this order.'
                    : "At most {$quote->maxPoints} points can be used on this order."]);
            }

            $this->loyalty->append($locked, $partner->company_id, null, LedgerType::PartnerRedeem, -$points, $partner->name, $this->tag($partner, $ref));

            return ['points' => $points, 'discount' => $points * $settings->pointValue, 'balance' => $locked->points, 'repeated' => false];
        });
    }

    /**
     * @return array{points: int, balance: int|null}
     */
    public function reverse(LoyaltyPartner $partner, string $ref, ?string $reason): array
    {
        $first = $this->entries($partner, $ref)->first();
        if ($first === null) {
            return ['points' => 0, 'balance' => null];
        }

        return DB::transaction(function () use ($partner, $ref, $reason, $first) {
            $locked = $this->loyalty->lock($first->customer);
            $net = (int) $this->entries($partner, $ref)->sum('points');
            $entry = $net === 0 ? null : $this->loyalty->append(
                $locked, $partner->company_id, null, LedgerType::Reversal, -$net,
                trim($partner->name.($reason === null || $reason === '' ? '' : ': '.$reason)), $this->tag($partner, $ref),
            );

            return ['points' => $entry === null ? 0 : $entry->points, 'balance' => $locked->points];
        });
    }

    /** The customer with this phone, or null when Sufra doesn't know it. */
    private function find(string $phone): ?Customer
    {
        $user = User::query()->where('phone', $phone)->role(Role::Customer->value)->first();

        return $user === null ? null : Customer::for($user);
    }

    /** @return Builder<LoyaltyEntry> */
    private function entries(LoyaltyPartner $partner, string $ref)
    {
        return LoyaltyEntry::query()->where('partner_id', $partner->id)->where('external_ref', $ref);
    }

    /** @return array{partner_id: int, external_ref: string} */
    private function tag(LoyaltyPartner $partner, string $ref): array
    {
        return ['partner_id' => $partner->id, 'external_ref' => $ref];
    }
}

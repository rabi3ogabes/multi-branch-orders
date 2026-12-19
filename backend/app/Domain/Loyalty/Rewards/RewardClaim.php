<?php

namespace App\Domain\Loyalty\Rewards;

use App\Domain\Marketing\Models\Coupon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One swap of points for a reward, and the personal code it made.
 *
 * @property int $id
 * @property int $reward_id
 * @property int $customer_id
 * @property int $coupon_id
 * @property int $points
 * @property CarbonImmutable|null $created_at
 * @property-read LoyaltyReward $reward
 * @property-read Coupon $coupon
 */
class RewardClaim extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'loyalty_reward_claims';

    protected $fillable = ['reward_id', 'customer_id', 'coupon_id', 'points', 'created_at'];

    protected function casts(): array
    {
        return ['points' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<LoyaltyReward, $this> */
    public function reward(): BelongsTo
    {
        return $this->belongsTo(LoyaltyReward::class, 'reward_id');
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}

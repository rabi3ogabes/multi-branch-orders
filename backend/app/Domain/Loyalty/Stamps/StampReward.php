<?php

namespace App\Domain\Loyalty\Stamps;

use App\Domain\Marketing\Models\Coupon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A filled card, and the personal code it gave.
 *
 * @property int $id
 * @property int $stamp_card_id
 * @property int $customer_id
 * @property int $coupon_id
 * @property CarbonImmutable|null $created_at
 * @property-read StampCard $card
 * @property-read Coupon $coupon
 */
class StampReward extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'loyalty_stamp_rewards';

    protected $fillable = ['stamp_card_id', 'customer_id', 'coupon_id', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StampCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(StampCard::class, 'stamp_card_id');
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}

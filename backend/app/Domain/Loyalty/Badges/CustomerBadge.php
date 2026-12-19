<?php

namespace App\Domain\Loyalty\Badges;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A badge a customer earned, and the order that earned it.
 *
 * @property int $id
 * @property int $badge_id
 * @property int $customer_id
 * @property int|null $order_id
 * @property CarbonImmutable $earned_at
 * @property-read Badge $badge
 */
class CustomerBadge extends Model
{
    public $timestamps = false;

    protected $table = 'loyalty_customer_badges';

    protected $fillable = ['badge_id', 'customer_id', 'order_id', 'earned_at'];

    protected function casts(): array
    {
        return ['earned_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Badge, $this> */
    public function badge(): BelongsTo
    {
        return $this->belongsTo(Badge::class);
    }
}

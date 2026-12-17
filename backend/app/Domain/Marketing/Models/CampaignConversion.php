<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An order credited to a campaign message. `via` says why: the message's own
 * coupon was redeemed (`coupon`), or the message was opened shortly before
 * (`open`). Revenue is the order total once delivered, 0 if it was cancelled.
 *
 * @property int $id
 * @property int $order_id
 * @property int $campaign_message_id
 * @property string $via coupon | open
 * @property string $status pending | delivered | cancelled
 * @property int $revenue_minor
 * @property CarbonImmutable $attributed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read CampaignMessage $message
 */
class CampaignConversion extends Model
{
    public const VIA_COUPON = 'coupon';

    public const VIA_OPEN = 'open';

    public const PENDING = 'pending';

    public const DELIVERED = 'delivered';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'revenue_minor' => 'integer',
            'attributed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<CampaignMessage, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(CampaignMessage::class, 'campaign_message_id');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}

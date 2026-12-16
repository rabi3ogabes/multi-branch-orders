<?php

namespace App\Domain\Orders\Models;

use App\Domain\Orders\Enums\ActorType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an order's history: every status change, reroute and
 * escalation. Append-only; the audit trail and the analytics source.
 *
 * @property int $id
 * @property int $order_id
 * @property string $type status | rerouted | escalated | payment
 * @property string|null $from_status
 * @property string $to_status
 * @property ActorType $actor_type
 * @property int|null $actor_id
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable $created_at
 */
class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'actor_type' => ActorType::class,
            'meta' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}

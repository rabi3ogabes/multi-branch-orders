<?php

namespace App\Domain\Notifications\Models;

use App\Domain\Notifications\Enums\DeliveryStatus;
use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to reach one person on one channel, with what it cost. The router writes a
 * row per channel it tried or skipped; provider webhooks update status and cost later.
 *
 * @property int $id
 * @property int|null $company_id
 * @property int|null $brand_id
 * @property int|null $branch_id
 * @property int|null $user_id
 * @property int|null $order_id
 * @property string $event
 * @property NotificationChannel $channel
 * @property MessageCategory|null $category
 * @property DeliveryStatus $status
 * @property string|null $recipient phone (E.164) for WhatsApp, e-mail for email, null for push and in-app
 * @property string|null $template
 * @property string|null $provider_message_id
 * @property int $cost_minor
 * @property string|null $currency
 * @property string|null $reason
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $failed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User|null $user
 */
class NotificationLog extends Model
{
    protected $fillable = [
        'company_id', 'brand_id', 'branch_id', 'user_id', 'order_id', 'event', 'channel', 'category', 'status', 'recipient',
        'template', 'provider_message_id', 'cost_minor', 'currency', 'reason', 'meta',
        'sent_at', 'delivered_at', 'read_at', 'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'channel' => NotificationChannel::class,
            'category' => MessageCategory::class,
            'status' => DeliveryStatus::class,
            'cost_minor' => 'integer',
            'meta' => 'array',
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'read_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\SendOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One marketing message to one customer, from a trigger campaign or a
 * broadcast. `token` is the tracking secret carried as `mc` in the push data
 * and in links (`?mc=`); opening it sets `opened_at` once.
 *
 * @property int $id
 * @property int|null $campaign_id
 * @property int|null $broadcast_id
 * @property int $customer_id
 * @property int $company_id
 * @property int|null $brand_id
 * @property int|null $branch_id
 * @property CampaignTrigger $trigger
 * @property string|null $variant
 * @property string $dedupe_key
 * @property string $token
 * @property int|null $coupon_id
 * @property SendOutcome $outcome sent | unreachable
 * @property string|null $channel
 * @property int $cost_minor
 * @property string|null $link
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $opened_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Campaign|null $campaign
 * @property-read Broadcast|null $broadcast
 * @property-read Customer $customer
 * @property-read Coupon|null $coupon
 */
class CampaignMessage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'trigger' => CampaignTrigger::class,
            'outcome' => SendOutcome::class,
            'cost_minor' => 'integer',
            'meta' => 'array',
            'sent_at' => 'immutable_datetime',
            'opened_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** A fresh tracking token: 32 URL-safe characters. */
    public static function newToken(): string
    {
        do {
            $token = Str::random(32);
        } while (self::query()->where('token', $token)->exists());

        return $token;
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<Broadcast, $this> */
    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** @return HasMany<CampaignConversion, $this> */
    public function conversions(): HasMany
    {
        return $this->hasMany(CampaignConversion::class);
    }
}

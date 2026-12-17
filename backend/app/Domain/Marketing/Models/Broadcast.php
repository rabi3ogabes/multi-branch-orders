<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Marketing\Broadcasts\BroadcastStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A one-off message to a segment, sent at `scheduled_at` by
 * `marketing:broadcasts`, split between weighted A/B variants.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $brand_id
 * @property string $name
 * @property array<string, mixed>|null $segment SegmentQuery definition
 * @property list<array{key: string, weight: int, copy: array<string, array{title: string, body: string}>, reward?: array<string, mixed>|null}> $variants
 * @property string $channel auto | push
 * @property string|null $link
 * @property BroadcastStatus $status
 * @property CarbonImmutable|null $scheduled_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property int $cursor last customer id handled
 * @property int $audience_count
 * @property int $sent_count
 * @property int $skipped_count
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Company $company
 * @property-read Brand|null $brand
 */
class Broadcast extends Model
{
    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'draft',
        'channel' => 'auto',
        'cursor' => 0,
        'audience_count' => 0,
        'sent_count' => 0,
        'skipped_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'segment' => 'array',
            'variants' => 'array',
            'status' => BroadcastStatus::class,
            'scheduled_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'cursor' => 'integer',
            'audience_count' => 'integer',
            'sent_count' => 'integer',
            'skipped_count' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return HasMany<CampaignMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(CampaignMessage::class);
    }
}

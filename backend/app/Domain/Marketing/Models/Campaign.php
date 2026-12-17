<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A trigger campaign: the company default (brand_id null) or a brand's
 * override. Read through CampaignCatalog, which fills in the trigger's
 * defaults for anything not stored here.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $brand_id
 * @property CampaignTrigger $trigger
 * @property string $name
 * @property bool $enabled
 * @property int|null $cooldown_hours null: the trigger's default
 * @property array<string, mixed>|null $params overrides of the trigger's params()
 * @property array<string, mixed>|null $reward CouponSpec::toArray()
 * @property array<string, array{title?: string, body?: string}>|null $copy
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Company $company
 * @property-read Brand|null $brand
 */
class Campaign extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'trigger' => CampaignTrigger::class,
            'enabled' => 'boolean',
            'cooldown_hours' => 'integer',
            'params' => 'array',
            'reward' => 'array',
            'copy' => 'array',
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

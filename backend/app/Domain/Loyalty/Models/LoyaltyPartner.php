<?php

namespace App\Domain\Loyalty\Models;

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Another system of the company that shares the points balance (the
 * drive-thru): it earns points for its orders and spends them at its
 * checkout, by the customer's phone. It signs every call with its secret,
 * which is encrypted here and shown once, when created or rotated. Its
 * points follow the loyalty settings of its brand.
 *
 * @property int $id
 * @property int $company_id
 * @property int $brand_id
 * @property string $name
 * @property string $key public id, sent in X-Sufra-Partner
 * @property string $secret
 * @property bool $is_active
 * @property CarbonImmutable|null $last_used_at
 * @property-read Brand $brand
 */
class LoyaltyPartner extends Model
{
    protected $fillable = ['company_id', 'brand_id', 'name', 'key', 'secret', 'is_active'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'is_active' => 'boolean',
            'last_used_at' => 'immutable_datetime',
        ];
    }

    public static function newKey(): string
    {
        return 'ltp_'.bin2hex(random_bytes(12));
    }

    public static function newSecret(): string
    {
        return 'lts_'.bin2hex(random_bytes(24));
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
}

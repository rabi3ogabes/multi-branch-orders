<?php

namespace App\Domain\Branches\Models;

use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantOwned;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A holiday or special day that replaces a branch's weekly hours.
 *
 * @property int $id
 * @property int $branch_id
 * @property CarbonImmutable $date
 * @property bool $is_closed
 * @property list<array{0: string, 1: string}>|null $hours
 * @property string|null $note
 */
class BranchHourException extends Model implements TenantOwned
{
    use BelongsToTenant;

    protected $fillable = ['branch_id', 'date', 'is_closed', 'hours', 'note'];

    public static function tenantKey(): array
    {
        return ['branch_id', 'branch'];
    }

    protected function casts(): array
    {
        return [
            'is_closed' => 'boolean',
            'hours' => 'array',
        ];
    }

    /**
     * A local calendar date: always stored as Y-m-d (the plain `date` cast
     * writes a time too on SQLite, which breaks lookups by date).
     *
     * @return Attribute<CarbonImmutable, mixed>
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => CarbonImmutable::parse($value)->startOfDay(),
            set: fn (mixed $value) => $value === null ? null : CarbonImmutable::parse($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) $value)->format('Y-m-d'),
        );
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}

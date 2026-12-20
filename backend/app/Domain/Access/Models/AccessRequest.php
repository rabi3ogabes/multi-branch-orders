<?php

namespace App\Domain\Access\Models;

use App\Domain\Access\Enums\RequestStatus;
use App\Domain\Access\Enums\RequestType;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request from a brand or branch manager to their company's HQ.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $brand_id
 * @property int|null $branch_id
 * @property int $user_id
 * @property RequestType $type
 * @property string|null $capability
 * @property string $subject
 * @property string|null $message
 * @property array<string, mixed>|null $payload
 * @property RequestStatus $status
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $requester
 * @property-read User|null $decider
 * @property-read Brand|null $brand
 * @property-read Branch|null $branch
 */
class AccessRequest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => RequestType::class,
            'status' => RequestStatus::class,
            'payload' => 'array',
            'decided_at' => 'immutable_datetime',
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
        return $this->belongsTo(Brand::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === RequestStatus::Pending;
    }

    /** "Burger House · West Bay", "Burger House", or null for the whole account. */
    public function scopeLabel(): ?string
    {
        $parts = array_filter([$this->brand?->localized('name'), $this->branch?->localized('name')]);

        return $parts === [] ? null : implode(' · ', $parts);
    }
}

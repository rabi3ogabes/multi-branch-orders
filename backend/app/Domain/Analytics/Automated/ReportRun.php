<?php

namespace App\Domain\Analytics\Automated;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An automated report sent (or being sent) to one person for one period.
 *
 * @property int $id
 * @property string $kind weekly|monthly
 * @property string $period weekly: Monday Y-m-d; monthly: Y-m
 * @property string $scope_key brand:{id}|company:{id}
 * @property int $company_id
 * @property int|null $brand_id
 * @property int $user_id
 * @property string|null $channel
 * @property bool $emailed
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class ReportRun extends Model
{
    public const WEEKLY = 'weekly';

    public const MONTHLY = 'monthly';

    protected $fillable = ['kind', 'period', 'scope_key', 'company_id', 'brand_id', 'user_id', 'channel', 'emailed', 'meta', 'sent_at'];

    protected function casts(): array
    {
        return [
            'emailed' => 'boolean',
            'meta' => 'array',
            'sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}

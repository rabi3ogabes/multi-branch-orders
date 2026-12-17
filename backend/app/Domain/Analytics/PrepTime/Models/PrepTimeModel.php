<?php

namespace App\Domain\Analytics\PrepTime\Models;

use App\Domain\Analytics\PrepTime\PrepModelSnapshot;
use App\Domain\Analytics\PrepTime\PrepModelStatus;
use App\Domain\Branches\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One training run of the v2 prep-time model for one branch.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $version
 * @property PrepModelStatus $status
 * @property bool $active
 * @property list<string> $features
 * @property array<string, float>|null $coefficients
 * @property float|null $intercept
 * @property float $lambda
 * @property int $samples after outlier trimming
 * @property int $outliers trimmed away
 * @property int $train_samples
 * @property int $holdout_samples
 * @property float|null $mae_v1 hold-out mean absolute error of v1, minutes
 * @property float|null $mae_v2 hold-out mean absolute error of v2, minutes
 * @property CarbonImmutable $window_from
 * @property CarbonImmutable $window_to
 * @property CarbonImmutable $trained_at
 * @property-read Branch $branch
 */
class PrepTimeModel extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => PrepModelStatus::class,
            'active' => 'boolean',
            'features' => 'array',
            'coefficients' => 'array',
            'intercept' => 'float',
            'lambda' => 'float',
            'samples' => 'integer',
            'outliers' => 'integer',
            'train_samples' => 'integer',
            'holdout_samples' => 'integer',
            'mae_v1' => 'float',
            'mae_v2' => 'float',
            'window_from' => 'immutable_datetime',
            'window_to' => 'immutable_datetime',
            'trained_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function label(): string
    {
        return 'v2.'.$this->version;
    }

    /** Hold-out improvement over v1 as a fraction (0.12 = 12 % lower MAE). */
    public function improvement(): ?float
    {
        if ($this->mae_v1 === null || $this->mae_v2 === null || $this->mae_v1 <= 0) {
            return null;
        }

        return 1 - $this->mae_v2 / $this->mae_v1;
    }

    public function snapshot(): ?PrepModelSnapshot
    {
        if ($this->coefficients === null || $this->intercept === null) {
            return null;
        }

        return new PrepModelSnapshot(
            $this->id,
            $this->version,
            $this->intercept,
            array_map(fn ($value) => (float) $value, $this->coefficients),
        );
    }
}

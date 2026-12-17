<?php

namespace App\Domain\Analytics\PrepTime;

use App\Domain\Analytics\PrepTime\Math\RidgeRegression;
use App\Domain\Analytics\PrepTime\Math\SingularMatrix;
use App\Domain\Analytics\PrepTime\Models\PrepTimeModel;
use App\Domain\Branches\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Trains, evaluates and (de)activates a branch's v2 prep-time model.
 *
 *  1. Samples: finished orders of the last prep.v2_window_days (PrepHistory).
 *  2. Trim outliers: targets under half a minute (accept and ready tapped
 *     together), over 3 × v1, then — with 100+ samples — outside the 1st
 *     and 99th percentile.
 *  3. Hold-out: the newest 20 % by accept time. Ridge regression is fitted
 *     on the older 80 % and both models are scored on the hold-out by mean
 *     absolute error, each rounded as it would be served (v1 rounded up,
 *     v2 clamped and rounded up; no busy extra on either).
 *  4. Activate when samples ≥ prep.v2_min_samples AND
 *     MAE(v2) ≤ MAE(v1) × (1 − prep.v2_min_improvement_pct / 100), strictly
 *     lower. The stored coefficients are then refitted on all samples so the
 *     newest orders count too.
 *  5. Every run is stored (history). The new row is the branch's only
 *     active model when activated; otherwise every model of the branch is
 *     deactivated and the branch falls back to v1. The cache is forgotten.
 */
final class PrepModelTrainer
{
    /** Below this many samples nothing is fitted at all. */
    public const MIN_FIT_SAMPLES = 30;

    public const HOLDOUT_SHARE = 0.2;

    /** Percentile trimming only starts with this many samples. */
    public const PERCENTILE_TRIM_FROM = 100;

    public function __construct(
        private readonly PrepHistory $history,
        private readonly PrepSettings $settings,
        private readonly ActivePrepModels $models,
    ) {}

    public function train(Branch $branch, ?CarbonImmutable $now = null): PrepTimeModel
    {
        $now ??= CarbonImmutable::now();
        $from = $now->subDays($this->settings->windowDays($branch));
        $lambda = $this->settings->ridgeLambda($branch);

        $outcome = $this->evaluate(
            $this->history->samples($branch, $from, $now),
            $lambda,
            $this->settings->minSamples($branch),
            $this->settings->minImprovement($branch),
        );

        $model = DB::transaction(function () use ($branch, $outcome, $lambda, $from, $now): PrepTimeModel {
            // Postgres refuses FOR UPDATE on an aggregate, so the branch row is
            // the lock: it serialises version numbering even before a first model exists.
            Branch::query()->whereKey($branch->id)->lockForUpdate()->first();
            $version = (int) PrepTimeModel::query()->where('branch_id', $branch->id)->max('version') + 1;
            PrepTimeModel::query()->where('branch_id', $branch->id)->where('active', true)->update(['active' => false]);

            return PrepTimeModel::query()->create([
                'branch_id' => $branch->id,
                'version' => $version,
                'status' => $outcome->status,
                'active' => $outcome->status === PrepModelStatus::Activated,
                'features' => PrepFeatures::NAMES,
                'coefficients' => $outcome->coefficients,
                'intercept' => $outcome->intercept,
                'lambda' => $lambda,
                'samples' => $outcome->samples,
                'outliers' => $outcome->outliers,
                'train_samples' => $outcome->trainSamples,
                'holdout_samples' => $outcome->holdoutSamples,
                'mae_v1' => $outcome->maeV1,
                'mae_v2' => $outcome->maeV2,
                'window_from' => $from,
                'window_to' => $now,
                'trained_at' => $now,
            ]);
        });

        $this->models->forget($branch->id);

        return $model;
    }

    /**
     * @param  list<PrepSample>  $samples
     */
    public function evaluate(array $samples, float $lambda, int $minSamples, float $minImprovement): PrepTrainingOutcome
    {
        usort($samples, fn (PrepSample $a, PrepSample $b) => $a->acceptedAt <=> $b->acceptedAt);
        $kept = self::trim($samples);
        $n = count($kept);
        $outliers = count($samples) - $n;

        if ($n < self::MIN_FIT_SAMPLES) {
            return new PrepTrainingOutcome(PrepModelStatus::ThinData, $n, $outliers, 0, 0, null, null, null, null);
        }

        $split = (int) floor($n * (1 - self::HOLDOUT_SHARE));
        $train = array_slice($kept, 0, $split);
        $holdout = array_slice($kept, $split);

        try {
            $evaluated = $this->fit($train, $lambda);
            $final = $this->fit($kept, $lambda);
        } catch (SingularMatrix) {
            return new PrepTrainingOutcome(PrepModelStatus::NotBetter, $n, $outliers, count($train), count($holdout), null, null, null, null);
        }

        $errorV1 = 0.0;
        $errorV2 = 0.0;
        foreach ($holdout as $sample) {
            $errorV1 += abs((int) ceil(round($sample->v1(), 6)) - $sample->target);
            $errorV2 += abs($evaluated->minutes($sample->features, $sample->slowest, $sample->v1()) - $sample->target);
        }
        $maeV1 = $errorV1 / count($holdout);
        $maeV2 = $errorV2 / count($holdout);

        $status = match (true) {
            $n < $minSamples => PrepModelStatus::ThinData,
            $maeV2 < $maeV1 && $maeV2 <= $maeV1 * (1 - $minImprovement) => PrepModelStatus::Activated,
            default => PrepModelStatus::NotBetter,
        };

        return new PrepTrainingOutcome(
            $status, $n, $outliers, count($train), count($holdout),
            round($maeV1, 4), round($maeV2, 4), $final->intercept, $final->coefficients,
        );
    }

    /**
     * @param  list<PrepSample>  $samples
     * @return list<PrepSample>
     */
    public static function trim(array $samples): array
    {
        $kept = array_values(array_filter(
            $samples,
            fn (PrepSample $s) => $s->target >= 0.5 && $s->target <= 3 * max(1.0, $s->v1()),
        ));

        if (count($kept) < self::PERCENTILE_TRIM_FROM) {
            return $kept;
        }

        $targets = array_map(fn (PrepSample $s) => $s->target, $kept);
        sort($targets);
        $low = self::percentile($targets, 0.01);
        $high = self::percentile($targets, 0.99);

        return array_values(array_filter($kept, fn (PrepSample $s) => $s->target >= $low && $s->target <= $high));
    }

    /**
     * Linear interpolation between closest ranks.
     *
     * @param  list<float>  $sorted
     */
    public static function percentile(array $sorted, float $p): float
    {
        $position = $p * (count($sorted) - 1);
        $lower = (int) floor($position);
        $upper = (int) ceil($position);

        return $sorted[$lower] + ($sorted[$upper] - $sorted[$lower]) * ($position - $lower);
    }

    /**
     * @param  list<PrepSample>  $samples
     *
     * @throws SingularMatrix
     */
    private function fit(array $samples, float $lambda): PrepModelSnapshot
    {
        $fit = RidgeRegression::fit(
            array_map(fn (PrepSample $s) => PrepFeatures::row($s->features), $samples),
            array_map(fn (PrepSample $s) => $s->target, $samples),
            $lambda,
        );

        return new PrepModelSnapshot(0, 0, $fit['intercept'], array_combine(PrepFeatures::NAMES, $fit['coefficients']));
    }
}

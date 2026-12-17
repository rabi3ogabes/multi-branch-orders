<?php

namespace App\Domain\Analytics\PrepTime;

/** What one evaluation of the v2 model found, before it is stored. */
final readonly class PrepTrainingOutcome
{
    /**
     * @param  array<string, float>|null  $coefficients  fitted on all samples; null when nothing was fitted
     */
    public function __construct(
        public PrepModelStatus $status,
        public int $samples,
        public int $outliers,
        public int $trainSamples,
        public int $holdoutSamples,
        public ?float $maeV1,
        public ?float $maeV2,
        public ?float $intercept,
        public ?array $coefficients,
    ) {}
}

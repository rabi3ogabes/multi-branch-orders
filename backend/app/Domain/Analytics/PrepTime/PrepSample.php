<?php

namespace App\Domain\Analytics\PrepTime;

use Carbon\CarbonImmutable;

/** One finished order as a training example. */
final readonly class PrepSample
{
    /**
     * @param  array<string, float>  $features  keyed by PrepFeatures::NAMES
     * @param  float  $target  actual prep minutes (accepted → ready)
     */
    public function __construct(
        public array $features,
        public float $target,
        public int $slowest,
        public CarbonImmutable $acceptedAt,
    ) {}

    public function v1(): float
    {
        return $this->features['v1'];
    }
}

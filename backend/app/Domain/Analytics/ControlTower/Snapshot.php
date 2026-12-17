<?php

namespace App\Domain\Analytics\ControlTower;

use Carbon\CarbonImmutable;

/**
 * The control tower at one moment: the totals of the view, a row per brand
 * and a row per branch.
 */
final readonly class Snapshot
{
    /**
     * @param  list<KpiRow>  $brands
     * @param  list<KpiRow>  $branches
     */
    public function __construct(
        public KpiFigures $totals,
        public array $brands,
        public array $branches,
        public string $currency,
        public CarbonImmutable $at,
    ) {}

    public function branch(int $id): ?KpiRow
    {
        foreach ($this->branches as $row) {
            if ($row->id === $id) {
                return $row;
            }
        }

        return null;
    }

    public function brand(int $id): ?KpiRow
    {
        foreach ($this->brands as $row) {
            if ($row->id === $id) {
                return $row;
            }
        }

        return null;
    }
}

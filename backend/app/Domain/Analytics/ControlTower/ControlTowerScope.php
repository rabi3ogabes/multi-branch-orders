<?php

namespace App\Domain\Analytics\ControlTower;

/**
 * What one control tower view covers: a company, the branches shown, and
 * whether the viewer sees the whole company (HQ).
 */
final readonly class ControlTowerScope
{
    /**
     * @param  list<int>  $branchIds
     */
    public function __construct(
        public int $companyId,
        public array $branchIds,
        public bool $companyWide = false,
    ) {}
}

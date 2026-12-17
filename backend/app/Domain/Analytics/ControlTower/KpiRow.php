<?php

namespace App\Domain\Analytics\ControlTower;

use App\Domain\Branches\Enums\BranchStatus;

/**
 * One line of the control tower table: a brand (status null) or a branch.
 */
final readonly class KpiRow
{
    public function __construct(
        public int $id,
        public ?int $brandId,
        public string $nameEn,
        public string $nameAr,
        public KpiFigures $figures,
        public ?BranchStatus $status = null,
        public ?string $timezone = null,
    ) {}

    public function name(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $locale === 'ar' && $this->nameAr !== '' ? $this->nameAr : $this->nameEn;
    }
}

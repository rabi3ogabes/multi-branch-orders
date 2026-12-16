<?php

namespace App\Domain\Shared\Settings;

/**
 * The tenant context a setting is read for, e.g. "branch 12 of brand 3 of
 * company 1". Missing levels are skipped during resolution.
 */
final readonly class SettingScope
{
    public function __construct(
        public ?int $companyId = null,
        public ?int $brandId = null,
        public ?int $branchId = null,
    ) {}

    public static function global(): self
    {
        return new self;
    }

    /**
     * Levels to check, most specific first.
     *
     * @return list<array{0: SettingLevel, 1: int|null}>
     */
    public function chain(): array
    {
        $chain = [];

        if ($this->branchId !== null) {
            $chain[] = [SettingLevel::Branch, $this->branchId];
        }
        if ($this->brandId !== null) {
            $chain[] = [SettingLevel::Brand, $this->brandId];
        }
        if ($this->companyId !== null) {
            $chain[] = [SettingLevel::Company, $this->companyId];
        }
        $chain[] = [SettingLevel::Global, null];

        return $chain;
    }
}

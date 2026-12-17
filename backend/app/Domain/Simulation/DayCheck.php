<?php

namespace App\Domain\Simulation;

/**
 * One line of the simulate:day checklist: an automation that must have
 * fired during the simulated day.
 */
final readonly class DayCheck
{
    public function __construct(
        public string $key,
        public string $label,
        public bool $passed,
        public string $detail,
    ) {}
}

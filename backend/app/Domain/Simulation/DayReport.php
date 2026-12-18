<?php

namespace App\Domain\Simulation;

/**
 * What a simulated day proved: the automation checklist and the KPIs.
 */
final readonly class DayReport
{
    /**
     * @param  list<DayCheck>  $checks
     * @param  array{
     *     orders_planned: int, orders_placed: int, refused_at_checkout: int, delivered: int, cancelled: int,
     *     accepted: int, auto_accepted: int, auto_accept_pct: float|null,
     *     accept_p50_s: int|null, accept_p95_s: int|null, on_time_pct: float|null,
     *     drivers: int, simulated_minutes: int
     * }  $kpis
     */
    public function __construct(
        public array $checks,
        public array $kpis,
    ) {}

    public function passed(): bool
    {
        foreach ($this->checks as $check) {
            if (! $check->passed) {
                return false;
            }
        }

        return true;
    }

    public function check(string $key): ?DayCheck
    {
        foreach ($this->checks as $check) {
            if ($check->key === $key) {
                return $check;
            }
        }

        return null;
    }
}

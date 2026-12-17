<?php

use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Support\Stats;
use Carbon\CarbonImmutable;

it('averages, takes the nearest-rank p90 and guards empty input', function () {
    expect(Stats::avg([]))->toBeNull()
        ->and(Stats::avg([1, 2, 4]))->toBe(2.3)
        ->and(Stats::p90([]))->toBeNull()
        ->and(Stats::p90([7]))->toBe(7.0)
        ->and(Stats::p90(range(1, 10)))->toBe(9.0)
        ->and(Stats::p90(range(1, 11)))->toBe(10.0)
        ->and(Stats::p90([30, 10, 20]))->toBe(30.0);
});

it('works out shares, minutes and per-unit money safely', function () {
    $at = CarbonImmutable::parse('2026-12-07 09:00:00', 'UTC');

    expect(Stats::pct(1, 3))->toBe(33.3)
        ->and(Stats::pct(5, 0))->toBeNull()
        ->and(Stats::minutes($at, $at->addSeconds(90)))->toBe(1.5)
        ->and(Stats::minutes($at, $at->subMinute()))->toBeNull()
        ->and(Stats::minutes(null, $at))->toBeNull()
        ->and(Stats::perUnit(1000, 3))->toBe(333)
        ->and(Stats::perUnit(1000, 0))->toBe(0);
});

it('spans whole local days and steps back to the previous period', function () {
    $filter = new ReportFilter(1, [1], [1], '2026-12-07', '2026-12-13', timezone: 'Asia/Riyadh');

    expect($filter->days())->toBe(7)
        ->and($filter->start('Asia/Riyadh')->utc()->toDateTimeString())->toBe('2026-12-06 21:00:00')
        ->and($filter->end('Asia/Riyadh')->utc()->toDateTimeString())->toBe('2026-12-13 21:00:00')
        ->and($filter->end('UTC')->toDateTimeString())->toBe('2026-12-14 00:00:00');

    $previous = $filter->previous();
    expect([$previous->from, $previous->to])->toBe(['2026-11-30', '2026-12-06'])
        ->and($previous->signature())->not->toBe($filter->signature());

    $month = $filter->withRange('2026-11-01', '2026-11-30')->previous();
    expect([$month->from, $month->to])->toBe(['2026-10-02', '2026-10-31']);
});

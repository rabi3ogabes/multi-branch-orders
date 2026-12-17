<?php

use App\Domain\Dispatch\EarningsCalculator;
use Carbon\CarbonImmutable;

it('reads peak hours in the branch timezone, end exclusive', function (string $utc, bool $peak) {
    expect(EarningsCalculator::isPeak('12-14,19-23', CarbonImmutable::parse($utc), 'Asia/Riyadh'))->toBe($peak);
})->with([
    'before lunch (11:59 Riyadh)' => ['2026-12-18T08:59:00Z', false],
    'lunch starts (12:00 Riyadh)' => ['2026-12-18T09:00:00Z', true],
    'lunch (13:59 Riyadh)' => ['2026-12-18T10:59:00Z', true],
    'lunch ends (14:00 Riyadh)' => ['2026-12-18T11:00:00Z', false],
    'dinner (19:30 Riyadh)' => ['2026-12-18T16:30:00Z', true],
    'late (23:10 Riyadh)' => ['2026-12-18T20:10:00Z', false],
    '12:30 UTC is 15:30 in Riyadh' => ['2026-12-18T12:30:00Z', false],
]);

it('handles ranges past midnight and minutes', function () {
    $tz = 'Asia/Riyadh';
    expect(EarningsCalculator::isPeak('22-2', CarbonImmutable::parse('2026-12-18T22:30:00', $tz), $tz))->toBeTrue()
        ->and(EarningsCalculator::isPeak('22-2', CarbonImmutable::parse('2026-12-18T01:30:00', $tz), $tz))->toBeTrue()
        ->and(EarningsCalculator::isPeak('22-2', CarbonImmutable::parse('2026-12-18T02:00:00', $tz), $tz))->toBeFalse()
        ->and(EarningsCalculator::isPeak('11:30-12', CarbonImmutable::parse('2026-12-18T11:45:00', $tz), $tz))->toBeTrue();
});

it('ignores malformed ranges', function () {
    $at = CarbonImmutable::parse('2026-12-18T12:30:00', 'Asia/Riyadh');

    expect(EarningsCalculator::isPeak('', $at, 'Asia/Riyadh'))->toBeFalse()
        ->and(EarningsCalculator::isPeak('lunch, 99-100, 5', $at, 'Asia/Riyadh'))->toBeFalse()
        ->and(EarningsCalculator::isPeak('bad, 12-13', $at, 'Asia/Riyadh'))->toBeTrue();
});

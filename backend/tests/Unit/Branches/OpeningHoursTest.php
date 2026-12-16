<?php

use App\Domain\Branches\Support\OpeningHours;
use Carbon\CarbonImmutable;

// 2026-12-14 is a Monday.
function riyadh(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, 'Asia/Riyadh');
}

it('is open inside an interval and closed outside it', function () {
    $hours = new OpeningHours(['mon' => [['09:00', '23:00']]], [], 'Asia/Riyadh');

    expect($hours->isOpenAt(riyadh('2026-12-14 08:59')))->toBeFalse()
        ->and($hours->isOpenAt(riyadh('2026-12-14 09:00')))->toBeTrue()
        ->and($hours->isOpenAt(riyadh('2026-12-14 22:59')))->toBeTrue()
        ->and($hours->isOpenAt(riyadh('2026-12-14 23:00')))->toBeFalse();
});

it('evaluates in the branch timezone, not UTC', function () {
    $hours = new OpeningHours(['mon' => [['09:00', '10:00']]], [], 'Asia/Riyadh');

    // 06:30 UTC is 09:30 in Riyadh (UTC+3).
    expect($hours->isOpenAt(CarbonImmutable::parse('2026-12-14 06:30', 'UTC')))->toBeTrue();
});

it('handles intervals that run past midnight', function () {
    $hours = new OpeningHours(['fri' => [['18:00', '02:00']]], [], 'Asia/Riyadh');

    // 2026-12-18 is a Friday; 01:30 Saturday is still Friday's shift.
    expect($hours->isOpenAt(riyadh('2026-12-19 01:30')))->toBeTrue()
        ->and($hours->isOpenAt(riyadh('2026-12-19 02:00')))->toBeFalse()
        ->and($hours->closesAt(riyadh('2026-12-18 23:00'))?->format('Y-m-d H:i'))->toBe('2026-12-19 02:00');
});

it('supports split shifts and finds the next opening', function () {
    $hours = new OpeningHours(['mon' => [['12:00', '15:00'], ['18:00', '23:00']]], [], 'Asia/Riyadh');

    expect($hours->isOpenAt(riyadh('2026-12-14 16:00')))->toBeFalse()
        ->and($hours->nextOpening(riyadh('2026-12-14 16:00'))?->format('Y-m-d H:i'))->toBe('2026-12-14 18:00')
        ->and($hours->nextOpening(riyadh('2026-12-14 23:30'))?->format('Y-m-d H:i'))->toBe('2026-12-21 12:00')
        ->and($hours->nextOpening(riyadh('2026-12-14 13:00')))->toBeNull();
});

it('lets exceptions close a day or replace its hours', function () {
    $weekly = array_fill_keys(OpeningHours::DAYS, [['09:00', '23:00']]);
    $hours = new OpeningHours($weekly, [
        '2026-12-14' => [],
        '2026-12-15' => [['16:00', '20:00']],
    ], 'Asia/Riyadh');

    expect($hours->isOpenAt(riyadh('2026-12-14 12:00')))->toBeFalse()
        ->and($hours->nextOpening(riyadh('2026-12-14 12:00'))?->format('Y-m-d H:i'))->toBe('2026-12-15 16:00')
        ->and($hours->isOpenAt(riyadh('2026-12-15 12:00')))->toBeFalse()
        ->and($hours->isOpenAt(riyadh('2026-12-15 17:00')))->toBeTrue();
});

it('treats 24:00 as end of day for round-the-clock branches', function () {
    $hours = new OpeningHours(array_fill_keys(OpeningHours::DAYS, [['00:00', '24:00']]), [], 'Asia/Riyadh');

    expect($hours->isOpenAt(riyadh('2026-12-14 23:59')))->toBeTrue()
        ->and($hours->isOpenAt(riyadh('2026-12-15 00:00')))->toBeTrue();
});

it('validates hour maps', function () {
    expect(OpeningHours::validate(['mon' => [['09:00', '17:00']]]))->toBe([])
        ->and(OpeningHours::validate(['funday' => []]))->not->toBe([])
        ->and(OpeningHours::validate(['mon' => [['9am', '5pm']]]))->not->toBe([])
        ->and(OpeningHours::validate(['2026-12-25' => []], exceptions: true))->toBe([]);
});

it('finds the next business day’s opening for “closed today” and “until tomorrow”', function () {
    $hours = new OpeningHours([
        'mon' => [['09:00', '15:00'], ['18:00', '02:00']],
        'tue' => [['09:00', '15:00']],
        'wed' => [],
        'thu' => [['12:00', '23:00']],
    ], ['2026-12-15' => []], 'Asia/Riyadh');

    // Monday lunch: Tuesday is a holiday and Wednesday has no hours, so Thursday noon.
    expect($hours->nextDayOpening(riyadh('2026-12-14 12:00'))->format('Y-m-d H:i'))->toBe('2026-12-17 12:00')
        // 01:00 Tuesday is still Monday's late shift: same answer.
        ->and($hours->nextDayOpening(riyadh('2026-12-15 01:00'))->format('Y-m-d H:i'))->toBe('2026-12-17 12:00')
        // Before Thursday's opening, "today" is Thursday: skip to next Monday.
        ->and($hours->nextDayOpening(riyadh('2026-12-17 08:00'))->format('Y-m-d H:i'))->toBe('2026-12-21 09:00');
});

it('falls back to the next local midnight without hours', function () {
    $hours = new OpeningHours([], [], 'Asia/Riyadh');

    expect($hours->nextDayOpening(riyadh('2026-12-14 12:00'))->format('Y-m-d H:i'))->toBe('2026-12-15 00:00');
});

<?php

use App\Domain\Analytics\PrepTime\PrepFeatures;
use App\Domain\Analytics\PrepTime\PrepModelSnapshot;
use Carbon\CarbonImmutable;

it('clamps v2 to between the slowest item, half of v1 and two and a half times v1', function () {
    // Inside the band: rounded up.
    expect(PrepModelSnapshot::clamp(17.2, 10, 16.0))->toBe(18)
        // Below the slowest item.
        ->and(PrepModelSnapshot::clamp(4.0, 10, 12.0))->toBe(10)
        // Below half of v1 (v1 = 30, slowest 5).
        ->and(PrepModelSnapshot::clamp(3.0, 5, 30.0))->toBe(15)
        // Above 2.5 × v1.
        ->and(PrepModelSnapshot::clamp(90.0, 10, 20.0))->toBe(50)
        // Float noise does not add a minute.
        ->and(PrepModelSnapshot::clamp(12.0000000001, 5, 12.0))->toBe(12);
});

it('predicts intercept plus coefficients times features, then clamps', function () {
    $model = new PrepModelSnapshot(1, 3, 2.0, ['v1' => 1.0, 'queue' => 1.5]);

    expect($model->raw(['v1' => 10.0, 'queue' => 2.0]))->toBe(15.0)
        ->and($model->minutes(['v1' => 10.0, 'queue' => 2.0], 8, 10.0))->toBe(15)
        ->and($model->label())->toBe('v2.3')
        ->and(PrepModelSnapshot::fromArray($model->toArray()))->toEqual($model);
});

it('keeps the v1 arithmetic of the heuristic', function () {
    // 10-min burger ×1, two 5-min fries: 10 + 0.5×5 + 0.25×5×1 + 2×3 queue.
    $lines = [['minutes' => 5, 'quantity' => 2], ['minutes' => 10, 'quantity' => 1]];

    expect(PrepFeatures::v1Minutes($lines, 3, 2))->toBe(19.75)
        ->and(PrepFeatures::v1Minutes([], 3, 2))->toBe(0.0)
        ->and(PrepFeatures::slowest($lines))->toBe(10);
});

it('builds the feature vector with a cyclic hour and the weekend flag', function () {
    $lines = [['minutes' => 5, 'quantity' => 2], ['minutes' => 10, 'quantity' => 1]];
    $friday = CarbonImmutable::parse('2026-12-18 18:00', 'Asia/Riyadh');

    $features = PrepFeatures::vector($lines, 3, 19.75, $friday, [5, 6]);

    expect(array_keys($features))->toBe(PrepFeatures::NAMES)
        ->and($features['units'])->toBe(3.0)
        ->and($features['lines'])->toBe(2.0)
        ->and($features['slowest'])->toBe(10.0)
        ->and($features['sum_minutes'])->toBe(20.0)
        ->and($features['queue'])->toBe(3.0)
        ->and($features['hour_sin'])->toEqualWithDelta(-1.0, 1e-12)
        ->and($features['hour_cos'])->toEqualWithDelta(0.0, 1e-12)
        ->and($features['weekend'])->toBe(1.0)
        ->and(PrepFeatures::vector($lines, 3, 19.75, $friday->subDays(2), [5, 6])['weekend'])->toBe(0.0);
});

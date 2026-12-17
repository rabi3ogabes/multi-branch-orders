<?php

use App\Domain\Analytics\PrepTime\PrepFeatures;
use App\Domain\Analytics\PrepTime\PrepModelStatus;
use App\Domain\Analytics\PrepTime\PrepModelTrainer;
use App\Domain\Analytics\PrepTime\PrepSample;
use Carbon\CarbonImmutable;

/**
 * Synthetic history: random orders, every 20 minutes, whose true prep time
 * is a known linear function that v1 only approximates. $truth maps
 * (features, v1) to the target.
 *
 * @param  callable(array<string, float>, float): float  $truth
 * @return list<PrepSample>
 */
function syntheticSamples(int $n, callable $truth, int $seed = 11): array
{
    mt_srand($seed);
    $start = CarbonImmutable::parse('2026-10-01 10:00', 'UTC');
    $samples = [];
    for ($i = 0; $i < $n; $i++) {
        $lines = [];
        foreach (range(1, mt_rand(1, 3)) as $ignored) {
            $lines[] = ['minutes' => [5, 8, 10, 12, 15][mt_rand(0, 4)], 'quantity' => mt_rand(1, 3)];
        }
        $queue = mt_rand(0, 6);
        $at = $start->addMinutes(20 * $i);
        $v1 = PrepFeatures::v1Minutes($lines, $queue, 2);
        $features = PrepFeatures::vector($lines, $queue, $v1, $at->setTimezone('Asia/Riyadh'), [5, 6]);
        $samples[] = new PrepSample($features, $truth($features, $v1), PrepFeatures::slowest($lines), $at);
    }

    return $samples;
}

/** A kitchen slower per queued order and per unit than v1 assumes, slower at weekends. */
function kitchenTruth(): callable
{
    return fn (array $f, float $v1): float => 3.0 + 0.9 * $f['slowest'] + 0.2 * $f['sum_minutes'] + 3.5 * $f['queue']
        + 4.0 * $f['weekend'] + (mt_rand(-100, 100) / 100);
}

it('learns a known linear kitchen and beats v1 on the hold-out', function () {
    $outcome = app(PrepModelTrainer::class)->evaluate(syntheticSamples(400, kitchenTruth()), 0.05, 200, 0.05);

    expect($outcome->status)->toBe(PrepModelStatus::Activated)
        // p1/p99 trimming takes a few off each end.
        ->and($outcome->samples + $outcome->outliers)->toBe(400)
        ->and($outcome->outliers)->toBeLessThanOrEqual(10)
        ->and($outcome->trainSamples)->toBe((int) floor($outcome->samples * 0.8))
        ->and($outcome->trainSamples + $outcome->holdoutSamples)->toBe($outcome->samples)
        ->and($outcome->maeV2)->toBeLessThan(1.5)
        ->and($outcome->maeV2)->toBeLessThan($outcome->maeV1 * 0.5)
        ->and(array_keys($outcome->coefficients ?? []))->toBe(PrepFeatures::NAMES);

    // The learned model reproduces the truth on a fresh order: 12-min dish
    // ×2 and 5-min side ×1, 4 orders queued, on a weekday.
    $lines = [['minutes' => 12, 'quantity' => 2], ['minutes' => 5, 'quantity' => 1]];
    $v1 = PrepFeatures::v1Minutes($lines, 4, 2);
    $features = PrepFeatures::vector($lines, 4, $v1, CarbonImmutable::parse('2026-12-16 13:00', 'Asia/Riyadh'), [5, 6]);
    $raw = $outcome->intercept + array_sum(array_map(fn ($name) => $outcome->coefficients[$name] * $features[$name], PrepFeatures::NAMES));

    // 3 + 0.9×12 + 0.2×29 + 3.5×4 = 33.6
    expect($raw)->toEqualWithDelta(33.6, 1.0);
});

it('stays on v1 when there are too few samples', function () {
    $trainer = app(PrepModelTrainer::class);

    $few = $trainer->evaluate(syntheticSamples(20, kitchenTruth()), 0.05, 200, 0.05);
    expect($few->status)->toBe(PrepModelStatus::ThinData)
        ->and($few->coefficients)->toBeNull()
        ->and($few->maeV1)->toBeNull();

    // Enough to fit and report, not enough to trust.
    $some = $trainer->evaluate(syntheticSamples(150, kitchenTruth()), 0.05, 200, 0.05);
    expect($some->status)->toBe(PrepModelStatus::ThinData)
        ->and($some->maeV2)->toBeLessThan($some->maeV1);
});

it('does not activate a model that cannot beat v1', function () {
    // The kitchen cooks exactly what v1 says: nothing to learn.
    $exact = app(PrepModelTrainer::class)->evaluate(
        syntheticSamples(300, fn (array $f, float $v1): float => ceil($v1)), 0.05, 200, 0.05,
    );

    expect($exact->status)->toBe(PrepModelStatus::NotBetter)
        ->and($exact->maeV1)->toBe(0.0);
});

it('requires the improvement margin', function () {
    $outcome = app(PrepModelTrainer::class)->evaluate(syntheticSamples(400, kitchenTruth()), 0.05, 200, 0.95);

    expect($outcome->status)->toBe(PrepModelStatus::NotBetter);
});

it('trims impossible targets and extreme percentiles', function () {
    $samples = syntheticSamples(200, kitchenTruth());
    $at = CarbonImmutable::parse('2026-12-01 12:00');
    $features = $samples[0]->features;
    $samples[] = new PrepSample($features, 0.1, 5, $at);               // accept and ready tapped together
    $samples[] = new PrepSample($features, 3 * $features['v1'] + 5, 5, $at); // forgotten on the pass

    $kept = PrepModelTrainer::trim($samples);

    expect(count($kept))->toBeLessThanOrEqual(200)
        ->and(count($kept))->toBeGreaterThanOrEqual(194)
        ->and(collect($kept)->contains(fn (PrepSample $s) => $s->target < 0.5))->toBeFalse()
        ->and(PrepModelTrainer::percentile([1.0, 2.0, 3.0, 4.0, 5.0], 0.5))->toBe(3.0)
        ->and(PrepModelTrainer::percentile([0.0, 10.0], 0.25))->toBe(2.5);
});

<?php

use App\Domain\Analytics\PrepTime\Math\RidgeRegression;
use App\Domain\Analytics\PrepTime\Math\SingularMatrix;

/**
 * @return array{0: list<list<float>>, 1: list<float>}
 */
function ridgeData(int $n, float $noise, int $seed = 7): array
{
    mt_srand($seed);
    $x = [];
    $y = [];
    for ($i = 0; $i < $n; $i++) {
        $a = mt_rand(0, 2000) / 100;
        $b = mt_rand(0, 1000) / 100;
        $c = mt_rand(0, 1);
        $x[] = [$a, $b, (float) $c];
        $y[] = 4.0 + 1.5 * $a - 0.75 * $b + 6.0 * $c + (mt_rand(-1000, 1000) / 1000) * $noise;
    }

    return [$x, $y];
}

it('recovers exact coefficients with plain least squares', function () {
    [$x, $y] = ridgeData(50, 0.0);

    $fit = RidgeRegression::fit($x, $y, 0.0);

    expect($fit['intercept'])->toEqualWithDelta(4.0, 1e-8)
        ->and($fit['coefficients'])->toEqualWithDelta([1.5, -0.75, 6.0], 1e-8);
});

it('recovers coefficients approximately from noisy data with a small ridge penalty', function () {
    [$x, $y] = ridgeData(500, 1.0);

    $fit = RidgeRegression::fit($x, $y, 0.01);

    expect($fit['intercept'])->toEqualWithDelta(4.0, 0.3)
        ->and($fit['coefficients'][0])->toEqualWithDelta(1.5, 0.05)
        ->and($fit['coefficients'][1])->toEqualWithDelta(-0.75, 0.05)
        ->and($fit['coefficients'][2])->toEqualWithDelta(6.0, 0.2);
});

it('shrinks coefficients towards zero as λ grows', function () {
    [$x, $y] = ridgeData(200, 0.5);

    $small = RidgeRegression::fit($x, $y, 0.01)['coefficients'];
    $large = RidgeRegression::fit($x, $y, 100.0)['coefficients'];

    expect(abs($large[0]))->toBeLessThan(abs($small[0]))
        ->and(abs($large[2]))->toBeLessThan(abs($small[2]));
});

it('fails on collinear features without a penalty and solves them with one', function () {
    $x = [];
    $y = [];
    foreach (range(1, 20) as $i) {
        $x[] = [(float) $i, 2.0 * $i];
        $y[] = 3.0 + 5.0 * $i;
    }

    expect(fn () => RidgeRegression::fit($x, $y, 0.0))->toThrow(SingularMatrix::class);

    $fit = RidgeRegression::fit($x, $y, 0.001);
    $predicted = $fit['intercept'] + $fit['coefficients'][0] * 10 + $fit['coefficients'][1] * 20;

    expect($predicted)->toEqualWithDelta(53.0, 0.05);
});

it('gives a constant feature a zero coefficient', function () {
    $fit = RidgeRegression::fit([[1.0, 7.0], [2.0, 7.0], [3.0, 7.0]], [2.0, 4.0, 6.0], 0.0);

    expect($fit['coefficients'])->toEqualWithDelta([2.0, 0.0], 1e-9)
        ->and($fit['intercept'])->toEqualWithDelta(0.0, 1e-9);
});

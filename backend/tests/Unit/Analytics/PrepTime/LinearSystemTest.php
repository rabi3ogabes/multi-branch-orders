<?php

use App\Domain\Analytics\PrepTime\Math\LinearSystem;
use App\Domain\Analytics\PrepTime\Math\SingularMatrix;

it('solves a known 3×3 system', function () {
    // 2x + y − z = 8, −3x − y + 2z = −11, −2x + y + 2z = −3  →  (2, 3, −1)
    $x = LinearSystem::solve([[2, 1, -1], [-3, -1, 2], [-2, 1, 2]], [8, -11, -3]);

    expect($x[0])->toEqualWithDelta(2.0, 1e-9)
        ->and($x[1])->toEqualWithDelta(3.0, 1e-9)
        ->and($x[2])->toEqualWithDelta(-1.0, 1e-9);
});

it('pivots when the first diagonal entry is zero', function () {
    $x = LinearSystem::solve([[0, 1], [1, 0]], [4, 7]);

    expect($x)->toEqualWithDelta([7.0, 4.0], 1e-12);
});

it('solves a 1×1 system and the identity', function () {
    expect(LinearSystem::solve([[4]], [10]))->toEqualWithDelta([2.5], 1e-12)
        ->and(LinearSystem::solve([[1, 0, 0], [0, 1, 0], [0, 0, 1]], [1, 2, 3]))->toEqualWithDelta([1.0, 2.0, 3.0], 1e-12);
});

it('throws on a singular matrix', function () {
    LinearSystem::solve([[1, 2], [2, 4]], [3, 6]);
})->throws(SingularMatrix::class);

it('rejects a matrix that is not square', function () {
    LinearSystem::solve([[1, 2, 3], [4, 5, 6]], [1, 2]);
})->throws(InvalidArgumentException::class);

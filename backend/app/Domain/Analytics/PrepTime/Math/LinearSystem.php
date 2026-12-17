<?php

namespace App\Domain\Analytics\PrepTime\Math;

use InvalidArgumentException;

/**
 * Solves A·x = b for a small dense square matrix by Gaussian elimination
 * with partial pivoting. Good for the normal equations of a regression
 * with a dozen features; not meant for large or sparse systems.
 */
final class LinearSystem
{
    /** A pivot smaller than this (relative to the matrix scale) counts as zero. */
    public const EPSILON = 1e-10;

    /**
     * @param  array<int, array<int, float|int>>  $a  n×n, rows and columns indexed 0…n−1
     * @param  array<int, float|int>  $b  n
     * @return list<float>
     *
     * @throws SingularMatrix
     */
    public static function solve(array $a, array $b): array
    {
        $n = count($b);
        if (count($a) !== $n) {
            throw new InvalidArgumentException('The matrix must have one row per right-hand-side value.');
        }

        $m = [];
        $scale = 0.0;
        foreach ($a as $i => $row) {
            if (count($row) !== $n) {
                throw new InvalidArgumentException('The matrix must be square.');
            }
            $m[$i] = array_map('floatval', $row);
            $m[$i][] = (float) $b[$i];
            foreach ($row as $value) {
                $scale = max($scale, abs((float) $value));
            }
        }
        $tolerance = self::EPSILON * max(1.0, $scale);

        for ($col = 0; $col < $n; $col++) {
            $pivot = $col;
            for ($row = $col + 1; $row < $n; $row++) {
                if (abs($m[$row][$col]) > abs($m[$pivot][$col])) {
                    $pivot = $row;
                }
            }
            if (abs($m[$pivot][$col]) <= $tolerance) {
                throw new SingularMatrix("The matrix is singular (column {$col}).");
            }
            if ($pivot !== $col) {
                [$m[$col], $m[$pivot]] = [$m[$pivot], $m[$col]];
            }

            for ($row = $col + 1; $row < $n; $row++) {
                $factor = $m[$row][$col] / $m[$col][$col];
                if ($factor == 0.0) {
                    continue;
                }
                for ($k = $col; $k <= $n; $k++) {
                    $m[$row][$k] -= $factor * $m[$col][$k];
                }
            }
        }

        $x = array_fill(0, $n, 0.0);
        for ($row = $n - 1; $row >= 0; $row--) {
            $sum = $m[$row][$n];
            for ($k = $row + 1; $k < $n; $k++) {
                $sum -= $m[$row][$k] * $x[$k];
            }
            $x[$row] = $sum / $m[$row][$row];
        }

        return array_values($x);
    }
}

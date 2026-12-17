<?php

namespace App\Domain\Analytics\PrepTime\Math;

use InvalidArgumentException;

/**
 * Ordinary least squares with ridge (L2) regularisation, closed form.
 *
 * Each feature is standardised (z-score) first, so one λ means the same
 * shrinkage whatever a feature's unit; the intercept is never penalised.
 * With Z the standardised design matrix and y_c the centred target:
 *
 *   (ZᵀZ / n + λ·I) · β_z = Zᵀ·y_c / n
 *
 * β_z is mapped back to the raw feature scale (β_j = β_z,j / σ_j) and the
 * intercept becomes ȳ − Σ β_j·μ_j. A constant feature (σ = 0) carries no
 * information and gets a zero coefficient. λ > 0 keeps the system solvable
 * even when features are collinear; λ = 0 is plain OLS and throws
 * SingularMatrix on a rank-deficient design.
 */
final class RidgeRegression
{
    /**
     * @param  list<list<float|int>>  $x  n rows of p features
     * @param  list<float|int>  $y  n targets
     * @return array{intercept: float, coefficients: list<float>}
     *
     * @throws SingularMatrix
     */
    public static function fit(array $x, array $y, float $lambda): array
    {
        $n = count($y);
        if ($n === 0 || count($x) !== $n) {
            throw new InvalidArgumentException('Need at least one row, and one target per row.');
        }
        if ($lambda < 0) {
            throw new InvalidArgumentException('λ must not be negative.');
        }
        $p = count($x[0]);

        $mean = array_fill(0, $p, 0.0);
        foreach ($x as $row) {
            for ($j = 0; $j < $p; $j++) {
                $mean[$j] += (float) $row[$j] / $n;
            }
        }
        $sd = array_fill(0, $p, 0.0);
        foreach ($x as $row) {
            for ($j = 0; $j < $p; $j++) {
                $sd[$j] += (((float) $row[$j] - $mean[$j]) ** 2) / $n;
            }
        }
        $used = [];
        for ($j = 0; $j < $p; $j++) {
            $sd[$j] = sqrt($sd[$j]);
            if ($sd[$j] > 1e-9) {
                $used[] = $j;
            }
        }
        $yMean = array_sum(array_map('floatval', $y)) / $n;

        $coefficients = array_fill(0, $p, 0.0);
        if ($used !== []) {
            $q = count($used);
            $gram = array_fill(0, $q, array_fill(0, $q, 0.0));
            $rhs = array_fill(0, $q, 0.0);
            foreach ($x as $i => $row) {
                $z = [];
                foreach ($used as $k => $j) {
                    $z[$k] = ((float) $row[$j] - $mean[$j]) / $sd[$j];
                }
                $yc = (float) $y[$i] - $yMean;
                for ($a = 0; $a < $q; $a++) {
                    $rhs[$a] += $z[$a] * $yc / $n;
                    for ($b = $a; $b < $q; $b++) {
                        $gram[$a][$b] += $z[$a] * $z[$b] / $n;
                    }
                }
            }
            for ($a = 0; $a < $q; $a++) {
                $gram[$a][$a] += $lambda;
                for ($b = 0; $b < $a; $b++) {
                    $gram[$a][$b] = $gram[$b][$a];
                }
            }

            $beta = LinearSystem::solve($gram, $rhs);
            foreach ($used as $k => $j) {
                $coefficients[$j] = $beta[$k] / $sd[$j];
            }
        }

        $intercept = $yMean;
        for ($j = 0; $j < $p; $j++) {
            $intercept -= $coefficients[$j] * $mean[$j];
        }

        return ['intercept' => $intercept, 'coefficients' => array_values($coefficients)];
    }
}

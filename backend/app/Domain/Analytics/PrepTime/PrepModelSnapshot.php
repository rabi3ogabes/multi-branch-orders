<?php

namespace App\Domain\Analytics\PrepTime;

/**
 * The parts of an active model needed to predict, small enough to cache.
 *
 * Prediction = intercept + Σ coefficient × feature, then clamped so a
 * model can never stray far from the kitchen's reality:
 *   at least max(slowest item, 0.5 × v1), at most 2.5 × v1,
 * and rounded up to whole minutes.
 */
final readonly class PrepModelSnapshot
{
    public const MIN_V1_RATIO = 0.5;

    public const MAX_V1_RATIO = 2.5;

    /**
     * @param  array<string, float>  $coefficients  keyed by feature name
     */
    public function __construct(
        public int $id,
        public int $version,
        public float $intercept,
        public array $coefficients,
    ) {}

    /**
     * @param  array<string, float>  $features
     */
    public function raw(array $features): float
    {
        $value = $this->intercept;
        foreach ($this->coefficients as $name => $coefficient) {
            $value += $coefficient * ($features[$name] ?? 0.0);
        }

        return $value;
    }

    /**
     * @param  array<string, float>  $features
     */
    public function minutes(array $features, int $slowest, float $v1): int
    {
        return self::clamp($this->raw($features), $slowest, $v1);
    }

    public static function clamp(float $raw, int $slowest, float $v1): int
    {
        $low = max((float) $slowest, self::MIN_V1_RATIO * $v1);
        $high = max($low, self::MAX_V1_RATIO * $v1);

        // Round first so float noise (12.0000000001) does not add a minute.
        return (int) ceil(round(min(max($raw, $low), $high), 6));
    }

    public function label(): string
    {
        return PrepEstimate::v2Label($this->version);
    }

    /**
     * @return array{id: int, version: int, intercept: float, coefficients: array<string, float>}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'version' => $this->version, 'intercept' => $this->intercept, 'coefficients' => $this->coefficients];
    }

    /**
     * @param  array{id: int, version: int, intercept: float, coefficients: array<string, float>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['id'], $data['version'], $data['intercept'], $data['coefficients']);
    }
}

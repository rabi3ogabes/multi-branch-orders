<?php

namespace App\Domain\Maps;

/**
 * A road from one point to another: its line, length and driving time.
 */
final readonly class Route
{
    /**
     * @param  list<array{0: float, 1: float}>  $points  [lat, lng] pairs along the road
     */
    public function __construct(
        public array $points,
        public int $metres,
        public int $seconds,
        public string $provider,
    ) {}

    /**
     * @return array{points: list<array{0: float, 1: float}>, metres: int, seconds: int, provider: string}
     */
    public function toArray(): array
    {
        return [
            'points' => $this->points,
            'metres' => $this->metres,
            'seconds' => $this->seconds,
            'provider' => $this->provider,
        ];
    }

    /**
     * A route read back from the cache, or null when it isn't one.
     */
    public static function fromJson(string $json): ?self
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ! is_array($data['points'] ?? null)) {
            return null;
        }
        $points = [];
        foreach ($data['points'] as $point) {
            if (! is_array($point) || ! is_numeric($point[0] ?? null) || ! is_numeric($point[1] ?? null)) {
                return null;
            }
            $points[] = [(float) $point[0], (float) $point[1]];
        }
        $metres = $data['metres'] ?? null;
        $seconds = $data['seconds'] ?? null;
        $provider = $data['provider'] ?? null;

        return count($points) >= 2 && is_int($metres) && is_int($seconds) && is_string($provider)
            ? new self($points, $metres, $seconds, $provider)
            : null;
    }
}

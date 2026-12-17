<?php

namespace App\Domain\Marketing\Triggers\Weather;

/**
 * The weather at a place right now.
 */
final readonly class WeatherNow
{
    public function __construct(
        public float $precipitationMm,
        public ?int $weatherCode = null,
    ) {}

    /** @return array{precipitation_mm: float, weather_code: int|null} */
    public function toArray(): array
    {
        return ['precipitation_mm' => $this->precipitationMm, 'weather_code' => $this->weatherCode];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self((float) ($data['precipitation_mm'] ?? 0), isset($data['weather_code']) ? (int) $data['weather_code'] : null);
    }
}

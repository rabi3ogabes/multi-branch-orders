<?php

namespace App\Http\Requests\Api\V1\Driver;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * D3: 1–50 points. recorded_at within the last 24 h and at most 1 min ahead.
 */
class DriverLocationsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $now = CarbonImmutable::now();

        return [
            'points' => ['required', 'array', 'min:1', 'max:50'],
            'points.*' => ['required', 'array'],
            'points.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'points.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'points.*.accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'points.*.speed' => ['nullable', 'numeric', 'min:0', 'max:400'],
            'points.*.heading' => ['nullable', 'integer', 'min:0', 'max:360'],
            'points.*.battery' => ['nullable', 'integer', 'min:0', 'max:100'],
            'points.*.recorded_at' => [
                'required', 'date',
                'after_or_equal:'.$now->subDay()->toIso8601String(),
                'before_or_equal:'.$now->addMinute()->toIso8601String(),
            ],
        ];
    }

    /**
     * @return list<array{lat: float, lng: float, accuracy: float|null, speed: float|null, heading: int|null, battery: int|null, recorded_at: CarbonImmutable}>
     */
    public function points(): array
    {
        $points = [];
        foreach ((array) $this->validated('points') as $point) {
            $p = (array) $point;
            $points[] = [
                'lat' => (float) $p['lat'],
                'lng' => (float) $p['lng'],
                'accuracy' => isset($p['accuracy']) ? (float) $p['accuracy'] : null,
                'speed' => isset($p['speed']) ? (float) $p['speed'] : null,
                'heading' => isset($p['heading']) ? ((int) $p['heading']) % 360 : null,
                'battery' => isset($p['battery']) ? (int) $p['battery'] : null,
                'recorded_at' => CarbonImmutable::parse((string) $p['recorded_at'])->utc(),
            ];
        }

        return $points;
    }
}

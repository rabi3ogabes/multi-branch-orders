<?php

namespace App\Http\Requests\Api\V1\Driver\Concerns;

use App\Domain\Dispatch\DriverFix;

/**
 * Optional `lat`, `lng` and `accuracy` (metres): where the phone was as the
 * driver tapped. Arrival steps check them against the place.
 */
trait ReadsDriverFix
{
    /**
     * @return array<string, list<string>>
     */
    protected function fixRules(): array
    {
        return [
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ];
    }

    public function fix(): ?DriverFix
    {
        $lat = $this->validated('lat');
        $lng = $this->validated('lng');
        if ($lat === null || $lng === null) {
            return null;
        }
        $accuracy = $this->validated('accuracy');

        return new DriverFix((float) $lat, (float) $lng, $accuracy === null ? null : (float) $accuracy);
    }
}

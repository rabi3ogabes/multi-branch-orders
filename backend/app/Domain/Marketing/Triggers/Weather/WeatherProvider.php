<?php

namespace App\Domain\Marketing\Triggers\Weather;

/**
 * Current weather for the moment campaigns ("rainy"). Null when it can't
 * be known right now (the rule then doesn't fire).
 */
interface WeatherProvider
{
    public function current(float $lat, float $lng): ?WeatherNow;
}

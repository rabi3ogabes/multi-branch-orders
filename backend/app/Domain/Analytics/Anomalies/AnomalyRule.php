<?php

namespace App\Domain\Analytics\Anomalies;

use Carbon\CarbonImmutable;

interface AnomalyRule
{
    /**
     * Everything above its threshold right now (the detector applies the cooldown).
     *
     * @return list<Anomaly>
     */
    public function detect(CarbonImmutable $now): array;
}

<?php

namespace App\Domain\Dispatch;

/**
 * Where the driver's phone says they are as they tap a step: degrees, and
 * the fix's accuracy in metres when the phone gives one.
 */
final readonly class DriverFix
{
    public function __construct(
        public float $lat,
        public float $lng,
        public ?float $accuracyM = null,
    ) {}
}

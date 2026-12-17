<?php

namespace App\Domain\Analytics\Anomalies;

use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Branches\Models\Branch;

/**
 * Something a rule found, before the cooldown check: what it is, about whom,
 * the figures behind it and who should hear about it.
 */
final readonly class Anomaly
{
    /** The branch's managers (or its brand's, when it has none). */
    public const TO_BRANCH = 'branch';

    /** The brand's managers and the company's HQ admins. */
    public const TO_BRAND_AND_HQ = 'brand_hq';

    /** The company's HQ admins (dispatch). */
    public const TO_HQ = 'hq';

    /**
     * @param  array<string, string|int|float>  $replace  title/body placeholders
     * @param  array<string, mixed>  $meta  the figures, stored on the feed item
     * @param  self::TO_*  $audience
     */
    public function __construct(
        public AlertKind $kind,
        public AlertSeverity $severity,
        public int $companyId,
        public string $audience,
        public array $replace,
        public array $meta,
        public ?Branch $branch = null,
        public ?int $driverId = null,
    ) {}
}

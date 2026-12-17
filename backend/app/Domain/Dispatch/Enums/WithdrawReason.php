<?php

namespace App\Domain\Dispatch\Enums;

/** Why a trip was taken away from its driver (`trip.withdrawn`). */
enum WithdrawReason: string
{
    case DriverOffline = 'driver_offline';
    case DriverStalled = 'driver_stalled';
    case Cancelled = 'cancelled';
    case Manual = 'manual';

    public function alertReason(): ?AlertReason
    {
        return match ($this) {
            self::DriverOffline => AlertReason::DriverOffline,
            self::DriverStalled => AlertReason::DriverStalled,
            default => null,
        };
    }
}

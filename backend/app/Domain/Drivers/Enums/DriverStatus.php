<?php

namespace App\Domain\Drivers\Enums;

/** Where a driver stands right now. */
enum DriverStatus: string
{
    case Offline = 'offline';
    case Available = 'available';
    case OnTrip = 'on_trip';

    /**
     * Statuses the locator counts (when the driver was also seen recently).
     *
     * @return list<self>
     */
    public static function locatable(): array
    {
        return [self::Available, self::OnTrip];
    }
}

<?php

namespace App\Domain\Orders\Enums;

enum OrderType: string
{
    case Delivery = 'delivery';
    case Pickup = 'pickup';

    /** Order ahead, drive up, the bag comes to the car. Collected like pickup. */
    case DriveThru = 'drive_thru';

    /** The customer collects it at the branch (no driver, no fee). */
    public function collected(): bool
    {
        return $this !== self::Delivery;
    }
}

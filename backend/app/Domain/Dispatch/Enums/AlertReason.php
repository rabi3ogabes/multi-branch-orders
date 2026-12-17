<?php

namespace App\Domain\Dispatch\Enums;

/** Why HQ was alerted about a trip. */
enum AlertReason: string
{
    case NoDriver = 'no_driver';
    case DriverOffline = 'driver_offline';
    case DriverStalled = 'driver_stalled';
    case OfferMisses = 'offer_misses';
}

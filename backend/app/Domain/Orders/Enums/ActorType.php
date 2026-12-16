<?php

namespace App\Domain\Orders\Enums;

/** Who caused an order event. */
enum ActorType: string
{
    case System = 'system';
    case Customer = 'customer';
    case Staff = 'staff';
    case Driver = 'driver';
}

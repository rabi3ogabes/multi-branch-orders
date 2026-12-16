<?php

namespace App\Domain\Identity\Enums;

enum UserType: string
{
    case Staff = 'staff';
    case Driver = 'driver';
    case Customer = 'customer';
}

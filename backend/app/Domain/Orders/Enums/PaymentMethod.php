<?php

namespace App\Domain\Orders\Enums;

enum PaymentMethod: string
{
    /** Cash on delivery, or at the counter for pickup. */
    case Cash = 'cash';
    case Card = 'card';
}

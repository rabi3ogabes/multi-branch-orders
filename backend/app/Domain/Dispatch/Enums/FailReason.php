<?php

namespace App\Domain\Dispatch\Enums;

enum FailReason: string
{
    case CustomerUnreachable = 'customer_unreachable';
    case WrongAddress = 'wrong_address';
    case Refused = 'refused';
    case Other = 'other';
}

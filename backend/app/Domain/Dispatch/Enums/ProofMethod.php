<?php

namespace App\Domain\Dispatch\Enums;

enum ProofMethod: string
{
    case Otp = 'otp';
    case Photo = 'photo';

    /** Handed to the customer, no code: only where the admin turned the delivery code off. */
    case Handed = 'handed';
}

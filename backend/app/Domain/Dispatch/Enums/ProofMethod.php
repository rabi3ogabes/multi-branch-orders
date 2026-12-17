<?php

namespace App\Domain\Dispatch\Enums;

enum ProofMethod: string
{
    case Otp = 'otp';
    case Photo = 'photo';
}

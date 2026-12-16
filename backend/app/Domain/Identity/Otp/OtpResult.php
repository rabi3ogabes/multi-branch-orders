<?php

namespace App\Domain\Identity\Otp;

enum OtpResult
{
    case Valid;
    case Invalid;
    case Expired;
    case TooManyAttempts;
}

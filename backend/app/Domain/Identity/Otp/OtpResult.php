<?php

namespace App\Domain\Identity\Otp;

enum OtpResult
{
    case Valid;
    case Invalid;
    case Expired;
    case TooManyAttempts;
    /** Too many wrong codes for this phone across codes: no code is accepted until the lock ends. */
    case Locked;
}

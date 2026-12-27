<?php

namespace App\Domain\Identity\Otp;

use RuntimeException;
use Throwable;

/**
 * The code was made but could not be delivered (no WhatsApp on that number,
 * a template Meta paused, Meta unreachable).
 */
final class OtpNotSent extends RuntimeException
{
    /**
     * @param  array{expires_in: int, resend_in: int}  $timing  what the answer would have said
     */
    public function __construct(public readonly array $timing, Throwable $previous)
    {
        parent::__construct($previous->getMessage(), previous: $previous);
    }
}

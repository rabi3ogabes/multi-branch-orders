<?php

namespace App\Domain\Integrations;

/**
 * What came of one press while moving the sign-in codes to WhatsApp, in the
 * admin's language.
 */
final readonly class SignInCodesStep
{
    /**
     * @param  'success'|'info'|'danger'  $status  how the notification looks
     * @param  bool  $goesOn  whether there is something left to do in the same window
     */
    private function __construct(public string $status, public string $message, public bool $goesOn) {}

    public static function done(string $message): self
    {
        return new self('success', $message, false);
    }

    /** Meta is still reviewing the message. */
    public static function waiting(string $message): self
    {
        return new self('info', $message, false);
    }

    public static function codeSent(string $message): self
    {
        return new self('info', $message, true);
    }

    public static function failed(string $message): self
    {
        return new self('danger', mb_substr($message, 0, 250), true);
    }
}

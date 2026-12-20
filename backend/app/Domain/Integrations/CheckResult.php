<?php

namespace App\Domain\Integrations;

/**
 * The outcome of a provider's connection check, in the admin's language.
 */
final readonly class CheckResult
{
    private function __construct(public bool $ok, public string $message) {}

    public static function ok(string $message): self
    {
        return new self(true, $message);
    }

    public static function failed(string $message): self
    {
        return new self(false, mb_substr($message, 0, 250));
    }
}

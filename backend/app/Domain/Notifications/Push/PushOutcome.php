<?php

namespace App\Domain\Notifications\Push;

/** How a push to one user's devices went. */
final readonly class PushOutcome
{
    /**
     * @param  list<string>  $locales  languages the message went out in
     */
    public function __construct(
        public int $tokens,
        public int $gone,
        public array $locales,
    ) {}

    /** At least one token was still alive to receive it. */
    public function reached(): bool
    {
        return $this->tokens > $this->gone;
    }
}

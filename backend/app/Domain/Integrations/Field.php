<?php

namespace App\Domain\Integrations;

/**
 * One setting of a provider, as the admin form shows it. Secret fields are
 * stored encrypted, never sent back to the browser, and kept when the admin
 * leaves them empty on edit.
 */
final readonly class Field
{
    public const TEXT = 'text';

    public const SECRET = 'secret';

    /** A secret pasted as a block, e.g. a service-account JSON. */
    public const SECRET_BLOCK = 'secret_block';

    public const NUMBER = 'number';

    public const EMAIL = 'email';

    public const URL = 'url';

    public const SELECT = 'select';

    /**
     * @param  array<string, string>  $options  value => label key under integrations.options
     */
    public function __construct(
        public string $key,
        public string $type = self::TEXT,
        public bool $required = false,
        public string|int|null $default = null,
        public array $options = [],
        public bool $help = false,
    ) {}

    public function isSecret(): bool
    {
        return $this->type === self::SECRET || $this->type === self::SECRET_BLOCK;
    }
}

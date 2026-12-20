<?php

namespace App\Domain\Integrations\Drivers;

use App\Domain\Integrations\CheckResult;
use App\Domain\Integrations\Field;
use App\Domain\Integrations\IntegrationChannel;

/**
 * A kind of provider (SMTP, Firebase, Meta Cloud API, ...): the settings it
 * takes, the configuration it puts in place while active, and its check.
 */
interface IntegrationDriver
{
    public function key(): string;

    public function channel(): IntegrationChannel;

    /** @return list<Field> */
    public function fields(): array;

    /**
     * Configuration values this provider sets while it is active.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed> config key => value
     */
    public function config(array $settings): array;

    /**
     * Tries the provider for real with [$settings]. [$recipient] is where a
     * test message goes, for providers that send one.
     *
     * @param  array<string, mixed>  $settings
     */
    public function check(array $settings, ?string $recipient = null): CheckResult;

    /** Whether the check sends a message, and so needs a recipient. */
    public function checkNeedsRecipient(): bool;
}

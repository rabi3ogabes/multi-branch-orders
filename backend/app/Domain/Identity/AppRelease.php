<?php

namespace App\Domain\Identity;

use App\Domain\Identity\Enums\ClientApp;

/**
 * The version of an app every phone should run, and where to download it. The
 * staff apps are installed by hand, so nothing else tells a phone that a newer
 * one is out.
 */
final readonly class AppRelease
{
    private function __construct(
        public string $version,
        public string $url,
    ) {}

    /** Null for an app that isn't handed out this way (customers use the website). */
    public static function for(ClientApp $app): ?self
    {
        $version = (string) config("platform.{$app->value}_app.min_version");
        $url = (string) config("platform.{$app->value}_app.download_url");

        return $version === '' || $url === ''
            ? null
            : new self($version, str_replace('{version}', $version, $url));
    }

    /** Whether a phone on $version should update; one that never said its version should. */
    public function isNewerThan(?string $version): bool
    {
        return $version === null || version_compare($version, $this->version, '<');
    }
}

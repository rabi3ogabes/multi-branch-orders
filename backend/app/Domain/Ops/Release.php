<?php

namespace App\Domain\Ops;

/**
 * The release name Sentry tags errors with: SENTRY_RELEASE when set,
 * otherwise "multi-branch-orders@{APP_VERSION}", plus "+{short git sha}" when
 * the deployed folder is a git checkout. Read from files only (no shell).
 */
final class Release
{
    public static function name(?string $explicit, ?string $version, ?string $basePath = null): ?string
    {
        if (is_string($explicit) && trim($explicit) !== '') {
            return trim($explicit);
        }

        $version = is_string($version) ? trim($version) : '';
        $sha = self::gitSha($basePath ?? dirname(__DIR__, 3));

        if ($version === '' && $sha === null) {
            return null;
        }

        return 'multi-branch-orders@'.($version !== '' ? $version : '0.0.0').($sha !== null ? '+'.$sha : '');
    }

    /** The short sha of HEAD, from .git (a repo root above backend/ included). */
    public static function gitSha(string $basePath): ?string
    {
        foreach ([$basePath.'/.git', dirname($basePath).'/.git'] as $git) {
            $head = is_file($git.'/HEAD') ? file_get_contents($git.'/HEAD') : false;
            if (! is_string($head)) {
                continue;
            }
            $head = trim($head);

            if (str_starts_with($head, 'ref: ')) {
                $ref = substr($head, 5);
                $sha = is_file($git.'/'.$ref) ? file_get_contents($git.'/'.$ref) : false;
                if (! is_string($sha)) {
                    $sha = self::packedRef($git, $ref);
                }
            } else {
                $sha = $head;
            }

            if (is_string($sha) && preg_match('/^[0-9a-f]{40}$/', trim($sha)) === 1) {
                return substr(trim($sha), 0, 7);
            }
        }

        return null;
    }

    private static function packedRef(string $git, string $ref): ?string
    {
        $packed = is_file($git.'/packed-refs') ? file_get_contents($git.'/packed-refs') : false;
        if (! is_string($packed)) {
            return null;
        }

        foreach (explode("\n", $packed) as $line) {
            $parts = explode(' ', trim($line));
            if (count($parts) === 2 && $parts[1] === $ref) {
                return $parts[0];
            }
        }

        return null;
    }
}

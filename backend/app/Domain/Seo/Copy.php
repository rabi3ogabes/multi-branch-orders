<?php

namespace App\Domain\Seo;

/**
 * Typed access to the `web` translations.
 */
final class Copy
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function t(string $key, string $lang, array $replace = []): string
    {
        $line = trans('web.'.$key, $replace, $lang);

        return is_string($line) ? $line : $key;
    }
}

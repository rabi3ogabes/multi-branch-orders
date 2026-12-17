<?php

namespace App\Domain\Seo;

/**
 * JSON for a `<script type="application/ld+json">` block. `<`, `>` and `&`
 * are escaped, so no value can close the script element.
 */
final class JsonLd
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function encode(array $data): string
    {
        return (string) json_encode(
            $data,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PRESERVE_ZERO_FRACTION,
        );
    }
}

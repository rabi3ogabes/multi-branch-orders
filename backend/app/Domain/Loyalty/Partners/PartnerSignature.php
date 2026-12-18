<?php

namespace App\Domain\Loyalty\Partners;

/**
 * How a loyalty partner signs a call, the same scheme as the drive-thru's
 * webhooks: X-Sufra-Signature: "t=<unix time>,v1=<hex HMAC-SHA256 of
 * "<t>.<raw body>" with the partner's secret>". A signature older or newer
 * than five minutes is refused, so a captured call can't be replayed later.
 */
final class PartnerSignature
{
    public const HEADER = 'X-Sufra-Signature';

    public const KEY_HEADER = 'X-Sufra-Partner';

    public const TOLERANCE_SECONDS = 300;

    public static function header(string $secret, string $body, int $timestamp): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function verify(string $secret, string $body, ?string $header, int $now): bool
    {
        if ($header === null || $header === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$name] = $value;
        }

        $timestamp = filter_var($parts['t'] ?? null, FILTER_VALIDATE_INT);
        if ($timestamp === false || abs($now - $timestamp) > self::TOLERANCE_SECONDS || ($parts['v1'] ?? '') === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp.'.'.$body, $secret), $parts['v1']);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening headers on every response (customer web app, admin
 * panel, API). A header a controller already set is left alone.
 *
 * - The CSP is deliberately "lite": it stops framing, plugins, <base> and
 *   foreign form targets without restricting scripts, because Filament and
 *   Livewire rely on inline scripts and the web app loads the Firebase SDK.
 * - Geolocation stays allowed for our own pages (the customer web app picks
 *   the delivery spot); camera, microphone and the rest are off.
 * - HSTS is not set here: the host's TLS front adds it.
 */
final class SecurityHeaders
{
    /** @var array<string, string> */
    public const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(self), payment=(self), usb=(), interest-cohort=()',
        'Content-Security-Policy' => "frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'",
        'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}

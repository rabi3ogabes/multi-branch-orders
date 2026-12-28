<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uses the app's language (Accept-Language: ar / en) for API responses,
 * so validation and error messages come back in the user's language.
 */
class SetLocaleFromHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(self::localeFor($request));

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }

    /**
     * First supported language in the header (matching `ar-SA` to `ar`),
     * otherwise the app default. Always set explicitly, so a long-running
     * worker never carries one request's language into the next.
     */
    public static function localeFor(Request $request): string
    {
        /** @var list<string> $supported */
        $supported = config('platform.locales', ['en']);

        foreach ($request->getLanguages() as $language) {
            $primary = strtolower(strtok(str_replace('_', '-', $language), '-') ?: '');
            if (in_array($primary, $supported, true)) {
                return $primary;
            }
        }

        // Not app.locale: App::setLocale() overwrites that on every request.
        return (string) config('app.fallback_locale', 'en');
    }
}

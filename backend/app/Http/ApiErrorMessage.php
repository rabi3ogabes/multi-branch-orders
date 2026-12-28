<?php

namespace App\Http;

use App\Http\Middleware\SetLocaleFromHeader;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\BackedEnumCaseNotFoundException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The framework's own error texts ("Too Many Attempts.", "No query results
 * for model […]", "Server Error") are English and written for developers,
 * and the apps show whatever message the server sends. This puts a sentence
 * for the person in their place, in the app's language.
 *
 * Only `message` changes, and only when nobody wrote one: refusals with
 * their own text (a wrong app, too many wrong delivery codes) keep it, and
 * so do the status, the headers (Retry-After) and every other field.
 */
final class ApiErrorMessage
{
    /** Up to this long, "try again in 40 seconds" says more than "later". */
    private const COUNTED_WAIT = 90;

    /** Texts Laravel and Sanctum send when the code gave none. */
    private const FRAMEWORK_TEXTS = ['This action is unauthorized.', 'Invalid ability provided.', 'Not found.'];

    public static function localize(Response $response, Throwable $e, Request $request): Response
    {
        if (! $request->is('api/*') || ! $response instanceof JsonResponse) {
            return $response;
        }

        $message = self::message($e, $response, SetLocaleFromHeader::localeFor($request));
        $body = $response->getData(true);

        return $message === null || ! is_array($body)
            ? $response
            : $response->setData([...$body, 'message' => $message]);
    }

    private static function message(Throwable $e, JsonResponse $response, string $locale): ?string
    {
        if ($e instanceof ThrottleRequestsException) {
            $wait = (int) $response->headers->get('Retry-After', '0');
            if ($wait > 0 && $wait <= self::COUNTED_WAIT) {
                return trans_choice('errors.too_many_wait', $wait, [], $locale);
            }
        }

        $key = self::key($e, $response->getStatusCode());
        $text = $key === null ? null : __('errors.'.$key, [], $locale);

        return is_string($text) ? $text : null;
    }

    /** The line in lang/{locale}/errors.php, or null to leave the message as it is. */
    private static function key(Throwable $e, int $status): ?string
    {
        return match (true) {
            $e instanceof AuthenticationException => 'signed_out',
            $e instanceof ThrottleRequestsException => 'too_many',
            $e instanceof PostTooLargeException => 'too_large',
            $e instanceof HttpExceptionInterface => self::isFrameworkText($e) ? match (true) {
                $status === 401 => 'signed_out',
                $status === 403 => 'forbidden',
                $status === 404, $status === 405 => 'not_found',
                $status === 503 => 'maintenance',
                $status >= 500 => 'server',
                default => null,
            } : null,
            // Not an answer anyone chose: a fault. Developers keep the real text.
            $status === 500 && ! config('app.debug') => 'server',
            default => null,
        };
    }

    private static function isFrameworkText(HttpExceptionInterface $e): bool
    {
        $text = $e->getMessage();
        $cause = $e->getPrevious();

        return $text === ''
            || $text === (Response::$statusTexts[$e->getStatusCode()] ?? null)
            || in_array($text, self::FRAMEWORK_TEXTS, true)
            || $e->getStatusCode() === 405
            // "The route api/v1/… could not be found."
            || str_starts_with($text, 'The route ')
            || $cause instanceof RecordsNotFoundException
            || $cause instanceof BackedEnumCaseNotFoundException;
    }
}

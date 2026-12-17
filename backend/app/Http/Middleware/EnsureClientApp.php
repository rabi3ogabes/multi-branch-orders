<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only tokens issued to the given app (`app:restaurant`) pass; any other
 * app's token gets 403. Usage: `EnsureClientApp::class.':restaurant'`.
 */
final class EnsureClientApp
{
    public function handle(Request $request, Closure $next, string $app): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->tokenCan('app:'.$app), 403, __('restaurant.errors.wrong_app'));

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Enums\UserType;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only tokens issued to the given app (`app:restaurant`) pass; any other
 * app's token gets 403. Driver endpoints also need a driver account.
 * Usage: `EnsureClientApp::class.':restaurant'`.
 */
final class EnsureClientApp
{
    public function handle(Request $request, Closure $next, string $app): Response
    {
        $user = $request->user();
        $message = match ($app) {
            ClientApp::Driver->value => __('driver.errors.wrong_app'),
            ClientApp::Customer->value => __('customer.errors.wrong_app'),
            default => __('restaurant.errors.wrong_app'),
        };

        abort_unless($user instanceof User && $user->tokenCan('app:'.$app), 403, $message);

        if ($app === ClientApp::Driver->value) {
            abort_unless($user->type === UserType::Driver, 403, __('driver.errors.not_driver'));
        }

        return $next($request);
    }
}

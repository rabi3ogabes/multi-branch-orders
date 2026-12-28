<?php

use App\Domain\Dispatch\DispatchError;
use App\Domain\Orders\Routing\RouteUnavailable;
use App\Domain\Orders\TransitionDenied;
use App\Http\ApiErrorMessage;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocaleFromHeader;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Private channels are authorised with the apps' Sanctum tokens at
    // POST /api/broadcasting/auth.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [SetLocaleFromHeader::class]);
        // Every response, the admin panel's included (Filament has its own stack).
        $middleware->append(SecurityHeaders::class);
        // Signed-out callers: the API answers 401 JSON (whatever the Accept
        // header says); anything else goes to the admin sign-in. There is no
        // route named "login", which the default would look up and fail on.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : route('filament.admin.auth.login'),
        );
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        // Expected refusals, answered to the app as a 4xx with a message for the person
        // (a driver too far to check in, a branch closed, an address outside every zone, a
        // status change the lifecycle doesn't allow). They are not faults: kept out of the
        // error log and Sentry so those show only what needs fixing. A queued job that
        // throws one still lands in failed jobs.
        $exceptions->dontReport([
            DispatchError::class,
            RouteUnavailable::class,
            TransitionDenied::class,
        ]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // "Too Many Attempts.", "Server Error" and the like, in the person's own language.
        $exceptions->respond(ApiErrorMessage::localize(...));
    })->create();

<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Demo\DemoAccounts;
use App\Domain\Identity\Enums\ClientApp;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * GET /demo/accounts?app=driver: the demo accounts an app's sign-in screen
 * offers as one-tap buttons, with the demo code. 404 outside demo sites, so
 * the apps simply show nothing there.
 */
class DemoAccountsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(DemoAccounts::enabled(), 404);

        $app = ClientApp::from($request->validate([
            'app' => ['required', Rule::enum(ClientApp::class)],
        ])['app']);

        return response()->json(['data' => [
            'code' => DemoAccounts::code(),
            'accounts' => DemoAccounts::forApp($app),
        ]]);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Notifications\Push\PushClientConfig;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * GET /push-config?app=driver&platform=android: what an app starts Firebase
 * with, from Settings → Integrations → Push. `enabled: false` until the
 * values for that app are there; the app then runs without push.
 */
class PushConfigController extends Controller
{
    public function __invoke(Request $request, PushClientConfig $config): JsonResponse
    {
        $input = $request->validate([
            'app' => ['required', Rule::enum(ClientApp::class)],
            'platform' => ['required', 'in:web,android'],
        ]);

        return response()->json(['data' => $config->for(ClientApp::from($input['app']), $input['platform'])])
            ->header('Cache-Control', 'public, max-age=300');
    }
}

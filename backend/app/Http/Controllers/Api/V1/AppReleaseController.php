<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\AppRelease;
use App\Domain\Identity\Enums\ClientApp;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * GET /app-release?app=driver: the version this app should be on and its
 * download, or null when the app isn't handed out as a download. The app
 * compares it with its own and offers the update.
 */
class AppReleaseController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate(['app' => ['required', Rule::enum(ClientApp::class)]]);
        $release = AppRelease::for(ClientApp::from($input['app']));

        return response()
            ->json(['data' => $release === null ? null : ['version' => $release->version, 'url' => $release->url]])
            ->header('Cache-Control', 'public, max-age=300');
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\DeviceRegistry;
use App\Domain\Identity\Models\Device;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RegisterDeviceRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Push registration. Apps call store() on sign-in and whenever Firebase
 * rotates the token, and destroy() when the user turns notifications off.
 */
class DeviceController extends Controller
{
    public function store(RegisterDeviceRequest $request, DeviceRegistry $devices): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = PersonalAccessToken::findToken((string) $request->bearerToken());
        $tokenId = $token !== null && $token->tokenable_id === $user->id ? (int) $token->getKey() : null;
        $app = $request->input('app') ?? $this->appFromToken($token);

        $device = $devices->register(
            $user,
            $request->string('fcm_token')->toString(),
            $request->string('platform')->toString(),
            (string) $app,
            $tokenId,
            $request->input('app_version'),
            app()->getLocale(),
        );

        return response()->json(['data' => [
            'id' => $device->id,
            'platform' => $device->platform,
            'app' => $device->app,
        ]], $device->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request): Response
    {
        $validated = $request->validate(['fcm_token' => ['required', 'string', 'max:512']]);

        /** @var User $user */
        $user = $request->user();
        Device::where('user_id', $user->id)->where('fcm_token', $validated['fcm_token'])->delete();

        return response()->noContent();
    }

    private function appFromToken(?PersonalAccessToken $token): string
    {
        if ($token !== null) {
            foreach ($token->abilities ?? [] as $ability) {
                if (is_string($ability) && str_starts_with($ability, 'app:')) {
                    return substr($ability, 4);
                }
            }
        }

        return 'customer';
    }
}

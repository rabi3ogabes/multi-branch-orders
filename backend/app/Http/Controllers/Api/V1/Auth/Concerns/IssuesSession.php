<?php

namespace App\Http\Controllers\Api\V1\Auth\Concerns;

use App\Domain\Identity\DeviceRegistry;
use App\Domain\Identity\Enums\ClientApp;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The end of every sign-in (OTP code or WhatsApp link): mark the phone verified, issue
 * a device token scoped to the app, optionally register the device for push, and answer
 * with the same session payload.
 */
trait IssuesSession
{
    /**
     * @param  array<string, mixed>  $extra  more keys for `data`
     */
    protected function issueSession(Request $request, User $user, ClientApp $app, DeviceRegistry $devices, bool $isNew, array $extra = []): JsonResponse
    {
        $user->forceFill([
            'phone_verified_at' => $user->phone_verified_at ?? now(),
            'last_login_at' => now(),
        ])->save();

        $token = $user->createToken($request->string('device_name')->toString(), [$app->ability()]);

        if ($request->filled('fcm_token')) {
            $devices->register(
                $user,
                $request->string('fcm_token')->toString(),
                $request->string('platform')->toString(),
                $app->value,
                $token->accessToken->getKey(),
                $request->input('app_version'),
                app()->getLocale(),
            );
        }

        $user->load('branches');

        return response()->json(['data' => [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'is_new' => $isNew,
            'user' => (new UserResource($user))->resolve($request),
            ...$extra,
        ]]);
    }
}

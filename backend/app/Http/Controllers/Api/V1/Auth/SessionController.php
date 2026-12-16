<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Identity\DeviceRegistry;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

class SessionController extends Controller
{
    public function me(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        return new UserResource($user->load('branches'));
    }

    /**
     * Signs this device out: revokes its token and stops its pushes.
     */
    public function logout(Request $request, DeviceRegistry $devices): Response
    {
        // Look the token up from the header: a cookie or test session has
        // no personal access token to revoke.
        $token = PersonalAccessToken::findToken((string) $request->bearerToken());

        if ($token !== null && $token->tokenable_id === $request->user()?->getKey()) {
            $devices->forgetToken((int) $token->getKey());
            $token->delete();
        }

        return response()->noContent();
    }
}

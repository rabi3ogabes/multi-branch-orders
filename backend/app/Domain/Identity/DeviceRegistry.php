<?php

namespace App\Domain\Identity;

use App\Domain\Identity\Models\Device;
use App\Models\User;

/**
 * One row per FCM token. A token that moves to another account (shared
 * phone, sign-out then sign-in) is re-owned, so pushes never reach the
 * previous user.
 */
final class DeviceRegistry
{
    public function register(
        User $user,
        string $fcmToken,
        string $platform,
        string $app,
        ?int $tokenId = null,
        ?string $appVersion = null,
        ?string $locale = null,
    ): Device {
        return Device::updateOrCreate(['fcm_token' => $fcmToken], [
            'user_id' => $user->id,
            'token_id' => $tokenId,
            'platform' => $platform,
            'app' => $app,
            'app_version' => $appVersion,
            'locale' => $locale ?? $user->locale,
            'last_seen_at' => now(),
        ]);
    }

    public function forgetToken(int $tokenId): void
    {
        Device::where('token_id', $tokenId)->delete();
    }
}

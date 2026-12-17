<?php

namespace App\Domain\Marketing\Attribution;

use App\Domain\Marketing\Models\CampaignMessage;
use Carbon\CarbonImmutable;

/**
 * Marks a campaign message opened, once, from its tracking token (`mc` in
 * the push data and `?mc=` on web links). Unknown tokens are ignored.
 */
final class OpenTracker
{
    /** @return bool whether this call recorded the first open */
    public function open(string $token): bool
    {
        if (strlen($token) !== 32 || preg_match('/^[A-Za-z0-9]+$/', $token) !== 1) {
            return false;
        }

        return CampaignMessage::query()
            ->where('token', $token)
            ->whereNull('opened_at')
            ->update(['opened_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]) > 0;
    }
}

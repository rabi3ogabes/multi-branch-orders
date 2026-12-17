<?php

namespace App\Domain\Notifications\Push;

use Illuminate\Support\Facades\Log;

/**
 * Development and test driver: writes each push to the log, delivers nothing.
 */
final class LogPushSender implements PushSender
{
    public function send(PushMessage $message, array $tokens): array
    {
        Log::info('push', [
            'data' => $message->data,
            'high_priority' => $message->highPriority,
            // Never log whole tokens: they address a real device.
            'tokens' => array_map(static fn (string $t): string => substr($t, 0, 8).'…', $tokens),
        ]);

        return [];
    }
}

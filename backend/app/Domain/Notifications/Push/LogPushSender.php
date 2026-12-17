<?php

namespace App\Domain\Notifications\Push;

use Illuminate\Support\Facades\Log;

/**
 * Development and test driver: writes each push and topic change to the
 * log, delivers nothing.
 */
final class LogPushSender implements PushSender, PushTopics
{
    public function send(PushMessage $message, array $tokens): array
    {
        Log::info('push', [
            'data' => $message->data,
            'high_priority' => $message->highPriority,
            'notification' => $message->notification === null ? null : [
                'title' => $message->notification->title,
                'body' => $message->notification->body,
            ],
            'link' => $message->link,
            'tokens' => self::masked($tokens),
        ]);

        return [];
    }

    public function subscribe(string $topic, array $tokens): array
    {
        Log::info('push.topic.subscribe', ['topic' => $topic, 'tokens' => self::masked($tokens)]);

        return [];
    }

    public function unsubscribe(string $topic, array $tokens): array
    {
        Log::info('push.topic.unsubscribe', ['topic' => $topic, 'tokens' => self::masked($tokens)]);

        return [];
    }

    /**
     * Never log whole tokens: they address a real device.
     *
     * @param  list<string>  $tokens
     * @return list<string>
     */
    private static function masked(array $tokens): array
    {
        return array_map(static fn (string $t): string => substr($t, 0, 8).'…', $tokens);
    }
}

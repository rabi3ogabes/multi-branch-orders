<?php

namespace App\Domain\Notifications\Push;

/**
 * FCM topic membership, for broadcasts to every customer of a brand or an
 * area without listing tokens. Implemented by the same driver as PushSender
 * (log or fcm). Topic names: letters, digits and -_.~% only.
 */
interface PushTopics
{
    /**
     * @param  list<string>  $tokens
     * @return list<string> tokens the provider says are gone
     */
    public function subscribe(string $topic, array $tokens): array;

    /**
     * @param  list<string>  $tokens
     * @return list<string> tokens the provider says are gone
     */
    public function unsubscribe(string $topic, array $tokens): array;
}

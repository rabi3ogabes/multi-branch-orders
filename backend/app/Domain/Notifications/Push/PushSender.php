<?php

namespace App\Domain\Notifications\Push;

/**
 * Sends push messages to device tokens. Drivers: log (dev/test) and fcm.
 */
interface PushSender
{
    /**
     * @param  list<string>  $tokens
     * @return list<string> tokens the provider says are gone (app uninstalled, token rotated)
     */
    public function send(PushMessage $message, array $tokens): array;
}

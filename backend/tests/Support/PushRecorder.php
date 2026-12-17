<?php

namespace Tests\Support;

use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushSender;

/** Records every push instead of sending it. */
final class PushRecorder implements PushSender
{
    /** @var list<array{data: array<string, string>, tokens: list<string>, high: bool}> */
    public array $sent = [];

    public function send(PushMessage $message, array $tokens): array
    {
        $this->sent[] = ['data' => $message->data, 'tokens' => $tokens, 'high' => $message->highPriority];

        return [];
    }

    /**
     * @return list<array<string, string>>
     */
    public function ofType(string $type): array
    {
        return array_values(array_map(
            fn (array $push) => $push['data'],
            array_filter($this->sent, fn (array $push) => ($push['data']['type'] ?? null) === $type),
        ));
    }
}

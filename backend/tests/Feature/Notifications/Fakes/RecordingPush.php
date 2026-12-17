<?php

namespace Tests\Feature\Notifications\Fakes;

use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushSender;
use App\Domain\Notifications\Push\PushTopics;
use Illuminate\Contracts\Foundation\Application;

/** Records whole push messages and topic changes; reports chosen tokens as gone. */
final class RecordingPush implements PushSender, PushTopics
{
    /** @var list<array{message: PushMessage, tokens: list<string>}> */
    public array $sent = [];

    /** @var list<array{op: string, topic: string, tokens: list<string>}> */
    public array $topicOps = [];

    /** @param list<string> $gone */
    public function __construct(public array $gone = []) {}

    public static function install(Application $app, array $gone = []): self
    {
        $fake = new self($gone);
        $app->instance(PushSender::class, $fake);
        $app->instance(PushTopics::class, $fake);

        return $fake;
    }

    public function send(PushMessage $message, array $tokens): array
    {
        $this->sent[] = ['message' => $message, 'tokens' => $tokens];

        return array_values(array_intersect($tokens, $this->gone));
    }

    public function subscribe(string $topic, array $tokens): array
    {
        $this->topicOps[] = ['op' => 'subscribe', 'topic' => $topic, 'tokens' => $tokens];

        return array_values(array_intersect($tokens, $this->gone));
    }

    public function unsubscribe(string $topic, array $tokens): array
    {
        $this->topicOps[] = ['op' => 'unsubscribe', 'topic' => $topic, 'tokens' => $tokens];

        return [];
    }

    /**
     * @return list<array{message: PushMessage, tokens: list<string>}>
     */
    public function ofType(string $type): array
    {
        return array_values(array_filter($this->sent, fn (array $s) => ($s['message']->data['type'] ?? null) === $type));
    }
}

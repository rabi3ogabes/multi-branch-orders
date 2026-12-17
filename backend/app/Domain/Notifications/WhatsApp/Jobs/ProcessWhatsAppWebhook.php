<?php

namespace App\Domain\Notifications\WhatsApp\Jobs;

use App\Domain\Notifications\WhatsApp\Inbound\InboundHandler;
use App\Domain\Notifications\WhatsApp\Inbound\InboundMessage;
use App\Domain\Notifications\WhatsApp\Inbound\StatusUpdater;
use App\Domain\Shared\Queue\ReliableQueueWork;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The slow half of a WhatsApp webhook delivery (the controller only checks the signature
 * and answers 200). Safe to run twice: messages are deduplicated by id and status
 * updates never move backwards.
 */
class ProcessWhatsAppWebhook implements ShouldQueue
{
    use Queueable;
    use ReliableQueueWork;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public readonly array $payload) {}

    public function handle(InboundHandler $inbound, StatusUpdater $statuses): void
    {
        $this->deliverOnce(fn () => $this->process($inbound, $statuses));
    }

    private function process(InboundHandler $inbound, StatusUpdater $statuses): void
    {
        if (($this->payload['object'] ?? null) !== 'whatsapp_business_account') {
            return;
        }

        $ourNumber = (string) config('whatsapp.cloud.phone_number_id');

        foreach ($this->list($this->payload['entry'] ?? null) as $entry) {
            foreach ($this->list($entry['changes'] ?? null) as $change) {
                $value = $change['value'] ?? null;
                if (($change['field'] ?? null) !== 'messages' || ! is_array($value)) {
                    continue;
                }

                // One Meta app can serve several numbers: only handle ours.
                $number = $value['metadata']['phone_number_id'] ?? null;
                if ($ourNumber !== '' && is_string($number) && $number !== $ourNumber) {
                    continue;
                }

                $names = [];
                foreach ($this->list($value['contacts'] ?? null) as $contact) {
                    if (is_string($contact['wa_id'] ?? null) && is_string($contact['profile']['name'] ?? null)) {
                        $names[$contact['wa_id']] = $contact['profile']['name'];
                    }
                }

                foreach ($this->list($value['messages'] ?? null) as $raw) {
                    $message = InboundMessage::fromPayload($raw);
                    if ($message !== null) {
                        $inbound->handle($message, $names[$message->waId] ?? null);
                    }
                }

                foreach ($this->list($value['statuses'] ?? null) as $status) {
                    $statuses->apply($status);
                }
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}

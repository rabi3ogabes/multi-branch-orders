<?php

namespace App\Domain\Notifications\WhatsApp\Inbound;

use Carbon\CarbonImmutable;

/**
 * One customer message from a webhook's `messages` array, reduced to what the platform
 * acts on.
 */
final readonly class InboundMessage
{
    /**
     * @param  array<string, mixed>|null  $referral  click-to-WhatsApp ad referral, when present
     */
    public function __construct(
        public string $id,
        public string $waId,
        public CarbonImmutable $sentAt,
        public string $type,
        /** What the customer wrote, or the visible title of the button they tapped. */
        public ?string $text,
        /** The id of the reply button, list row or template quick-reply they tapped. */
        public ?string $replyId,
        public ?array $referral,
    ) {}

    /**
     * @param  array<string, mixed>  $message
     */
    public static function fromPayload(array $message): ?self
    {
        $id = $message['id'] ?? null;
        $from = $message['from'] ?? null;
        if (! is_string($id) || $id === '' || ! is_string($from) || preg_match('/^\d{6,15}$/', $from) !== 1) {
            return null;
        }

        $type = is_string($message['type'] ?? null) ? $message['type'] : 'unknown';
        $timestamp = $message['timestamp'] ?? null;
        $sentAt = is_numeric($timestamp)
            ? CarbonImmutable::createFromTimestampUTC((int) $timestamp)
            : CarbonImmutable::now('UTC');

        $text = null;
        $replyId = null;

        switch ($type) {
            case 'text':
                $text = self::string($message, ['text', 'body']);
                break;
            case 'interactive':
                $reply = $message['interactive']['button_reply'] ?? $message['interactive']['list_reply'] ?? null;
                if (is_array($reply)) {
                    $replyId = self::string($reply, ['id']);
                    $text = self::string($reply, ['title']);
                }
                break;
            case 'button':
                $replyId = self::string($message, ['button', 'payload']);
                $text = self::string($message, ['button', 'text']);
                break;
        }

        $referral = $message['referral'] ?? null;

        return new self(
            $id,
            $from,
            $sentAt,
            $type,
            $text,
            $replyId,
            is_array($referral) ? $referral : null,
        );
    }

    public function phone(): string
    {
        return '+'.$this->waId;
    }

    /** The customer arrived from a click-to-WhatsApp ad: a 72-hour free entry point. */
    public function isAdEntry(): bool
    {
        if ($this->referral === null) {
            return false;
        }

        return ($this->referral['source_type'] ?? null) === 'ad'
            || (is_string($this->referral['ctwa_clid'] ?? null) && $this->referral['ctwa_clid'] !== '');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $path
     */
    private static function string(array $data, array $path): ?string
    {
        foreach ($path as $key) {
            if (! is_array($data) || ! array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return is_string($data) && $data !== '' ? $data : null;
    }
}

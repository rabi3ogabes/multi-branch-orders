<?php

namespace App\Domain\Notifications\Templates;

/**
 * A message Sufra sends on its own (an order update, a manager alert): the
 * lines HQ can reword and the {placeholders} each line may use.
 */
final readonly class MessageEvent
{
    /**
     * @param  array<string, string>  $lines  line (title, body ...) => its key under lang/{locale}/notifications.php
     * @param  list<string>  $placeholders
     */
    public function __construct(
        public string $key,
        public string $audience,
        public array $lines,
        public array $placeholders,
    ) {}

    public function label(): string
    {
        $label = __('message_templates.events.'.$this->key);

        return is_string($label) ? $label : $this->key;
    }

    public function audienceLabel(): string
    {
        $label = __('message_templates.audiences.'.$this->audience);

        return is_string($label) ? $label : $this->audience;
    }

    /** The wording that ships with Sufra, in {placeholder} form. */
    public function defaultLine(string $line, string $locale): string
    {
        $file = lang_path($locale.'/notifications.php');
        $lines = is_file($file) ? require $file : [];
        $text = is_array($lines) ? data_get($lines, $this->lines[$line] ?? '') : null;

        return is_string($text) ? MessageEvents::toBraces($text) : '';
    }
}

<?php

namespace App\Domain\Notifications\Templates;

use App\Domain\Notifications\Templates\Models\MessageTemplate;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * HQ's wording, as lines laid over lang/{locale}/notifications.php. Every
 * producer that reads those lines (order updates, manager alerts, the daily
 * summary) picks it up on every channel.
 */
final class TemplateOverrides
{
    private const CACHE_KEY = 'message-templates.lines';

    private const VERSION_KEY = 'message-templates.version';

    private ?string $seenVersion = null;

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forever(self::VERSION_KEY, uniqid('', true));

        // Lines this process already loaded would keep the old wording.
        if (app()->resolved('translator')) {
            app('translator')->setLoaded([]);
        }
    }

    /**
     * Before a queued job: drop loaded lines when HQ changed a template
     * since this worker last looked.
     */
    public function refresh(): void
    {
        try {
            $version = Cache::get(self::VERSION_KEY);
        } catch (Throwable) {
            return;
        }
        $version = is_string($version) ? $version : '';
        if ($this->seenVersion !== $version && app()->resolved('translator')) {
            app('translator')->setLoaded([]);
        }
        $this->seenVersion = $version;
    }

    /** @return array<string, string> key under notifications.* => text in :placeholder form */
    public static function lines(string $locale): array
    {
        return self::all()[$locale] ?? [];
    }

    /** @return array<string, array<string, string>> */
    private static function all(): array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached)) {
                return self::clean($cached);
            }

            $all = [];
            foreach (MessageTemplate::query()->where('is_active', true)->get() as $template) {
                $event = $template->messageEvent();
                if ($event === null) {
                    continue;
                }
                foreach ($template->lines as $locale => $lines) {
                    foreach ($event->lines as $line => $key) {
                        $text = trim((string) ($lines[$line] ?? ''));
                        if ($text !== '') {
                            $all[$locale][$key] = MessageEvents::toColons($text);
                        }
                    }
                }
            }
            Cache::forever(self::CACHE_KEY, $all);

            return $all;
        } catch (Throwable) {
            // No database or cache yet: the shipped wording stays.
            return [];
        }
    }

    /**
     * @param  array<mixed>  $cached
     * @return array<string, array<string, string>>
     */
    private static function clean(array $cached): array
    {
        $all = [];
        foreach ($cached as $locale => $lines) {
            if (! is_string($locale) || ! is_array($lines)) {
                continue;
            }
            foreach ($lines as $key => $text) {
                if (is_string($key) && is_string($text)) {
                    $all[$locale][$key] = $text;
                }
            }
        }

        return $all;
    }
}

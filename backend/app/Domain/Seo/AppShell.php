<?php

namespace App\Domain\Seo;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The HTML shell the Flutter web build boots into, and a short-lived cache
 * of rendered public pages.
 */
final class AppShell
{
    /** Rendered public pages live this long; menu edits bust them sooner. */
    public const TTL_SECONDS = 300;

    public function __construct(private readonly Cache $cache) {}

    /** Whether `flutter build web` output has been deployed into public/. */
    public function built(): bool
    {
        return is_file(public_path('flutter_bootstrap.js'));
    }

    /**
     * Rendered HTML for a page, cached under every input that changes it.
     *
     * @param  list<string|int>  $parts  what identifies this rendering (page, brand, language, versions…)
     * @param  Closure(): string  $render
     */
    public function remember(array $parts, Closure $render): string
    {
        $key = 'web:page:'.implode(':', [...$parts, $this->built() ? 'app' : 'seo']);

        $html = $this->cache->get($key);
        if (is_string($html)) {
            return $html;
        }

        $html = $render();
        $this->cache->put($key, $html, self::TTL_SECONDS);

        return $html;
    }
}

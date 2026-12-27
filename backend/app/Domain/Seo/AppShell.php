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
     * The deployed web build's commit (build-commit.txt), or '' when none:
     * it versions the boot script so a new build never loads from a stale
     * browser cache.
     */
    public function version(): string
    {
        $file = public_path('build-commit.txt');

        return is_file($file) ? (string) preg_replace('/[^a-zA-Z0-9]/', '', (string) file_get_contents($file)) : '';
    }

    /**
     * The deployed build's main script (see tool/fetch-web-build.sh, which
     * names it after the build), or null when it isn't there. The page asks
     * for it right away instead of after the boot script has loaded.
     */
    public function mainScript(): ?string
    {
        $version = $this->version();
        $file = "main.{$version}.dart.js";

        return $version !== '' && is_file(public_path($file)) ? '/'.$file : null;
    }

    /**
     * Rendered HTML for a page, cached under every input that changes it.
     *
     * @param  list<string|int>  $parts  what identifies this rendering (page, brand, language, versions…)
     * @param  Closure(): string  $render
     */
    public function remember(array $parts, Closure $render): string
    {
        $key = 'web:page:'.implode(':', [...$parts, $this->built() ? 'app'.$this->version() : 'seo']);

        $html = $this->cache->get($key);
        if (is_string($html)) {
            return $html;
        }

        $html = $render();
        $this->cache->put($key, $html, self::TTL_SECONDS);

        return $html;
    }
}

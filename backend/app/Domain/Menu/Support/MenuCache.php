<?php

namespace App\Domain\Menu\Support;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Versioned cache keys for menus. Changing anything on a brand's menu (or a
 * branch override) bumps the brand's version, so every branch menu of that
 * brand is rebuilt on the next read. Works on any cache store, no tags needed.
 */
final class MenuCache
{
    public function __construct(private readonly Cache $cache) {}

    public function key(int $brandId, int $branchId, string $locale): string
    {
        return "menu:{$brandId}:v{$this->version($brandId)}:branch:{$branchId}:{$locale}";
    }

    /**
     * The brand's average dish prep time (storefront and food court ETAs),
     * rebuilt with the menu: products bump the same version.
     */
    public function typicalPrepKey(int $brandId): string
    {
        return "menu:{$brandId}:v{$this->version($brandId)}:typical-prep";
    }

    public function version(int $brandId): int
    {
        return (int) $this->cache->get($this->versionKey($brandId), 1);
    }

    public function bump(int $brandId): void
    {
        $key = $this->versionKey($brandId);
        if (! $this->cache->add($key, 2)) {
            $this->cache->increment($key);
        }
    }

    private function versionKey(int $brandId): string
    {
        return "menu:{$brandId}:version";
    }
}

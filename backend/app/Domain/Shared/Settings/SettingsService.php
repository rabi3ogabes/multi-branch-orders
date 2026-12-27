<?php

namespace App\Domain\Shared\Settings;

use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Cascading settings: branch → brand → company → global → config('platform.defaults').
 *
 * Each level's values are loaded with one query and cached until a value at
 * that level changes. What a request or queued job has read it keeps until it
 * ends, so a hot path (food court, routing, dispatch) costs one cache read per
 * level however many settings it asks for.
 */
final class SettingsService
{
    private const CACHE_PREFIX = 'settings:';

    /** Marks "no value at this level" (null is a valid stored value). */
    private const MISSING = "\0missing";

    public function __construct(private readonly CacheManager $caches) {}

    /**
     * Resolve a dotted key, e.g. `order.auto_accept`.
     */
    public function get(string $key, ?SettingScope $scope = null, mixed $default = null): mixed
    {
        foreach (($scope ?? SettingScope::global())->chain() as [$level, $id]) {
            $values = $this->level($level, $id);
            if (array_key_exists($key, $values)) {
                return $values[$key];
            }
        }

        $fallback = config('platform.defaults.'.$key, self::MISSING);

        return $fallback === self::MISSING ? $default : $fallback;
    }

    /**
     * Resolve several keys at once.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public function many(array $keys, ?SettingScope $scope = null): array
    {
        $resolved = [];
        foreach ($keys as $key) {
            $resolved[$key] = $this->get($key, $scope);
        }

        return $resolved;
    }

    /**
     * Where a key's effective value comes from, for the admin UI
     * ("inherited from brand").
     */
    public function sourceOf(string $key, SettingScope $scope): ?SettingLevel
    {
        foreach ($scope->chain() as [$level, $id]) {
            if (array_key_exists($key, $this->level($level, $id))) {
                return $level;
            }
        }

        return null;
    }

    public function set(string $key, mixed $value, SettingLevel $level, ?int $scopeId = null): void
    {
        $this->assertScope($level, $scopeId);

        Setting::query()->updateOrCreate(
            ['scope_type' => $level, 'scope_id' => $scopeId, 'key' => $key],
            ['value' => $value],
        );

        $this->flush($level, $scopeId);
    }

    /**
     * Remove an override so the level inherits again.
     */
    public function forget(string $key, SettingLevel $level, ?int $scopeId = null): void
    {
        $this->assertScope($level, $scopeId);

        Setting::query()
            ->where('scope_type', $level)
            ->where('scope_id', $scopeId)
            ->where('key', $key)
            ->delete();

        $this->flush($level, $scopeId);
    }

    public function flush(SettingLevel $level, ?int $scopeId = null): void
    {
        $this->cache()->forget($this->cacheKey($level, $scopeId));
    }

    /**
     * @return array<string, mixed>
     */
    private function level(SettingLevel $level, ?int $id): array
    {
        /** @var array<string, mixed> */
        return $this->cache()->rememberForever(
            $this->cacheKey($level, $id),
            fn (): array => Setting::query()
                ->where('scope_type', $level)
                ->where('scope_id', $id)
                ->pluck('value', 'key')
                ->all(),
        );
    }

    /**
     * The cache, remembering its answers for this request or job. Asked for
     * each time rather than kept: a queue worker lives for an hour, and only
     * the container knows when one job ends and the next begins.
     */
    private function cache(): Cache
    {
        return $this->caches->memo();
    }

    private function cacheKey(SettingLevel $level, ?int $id): string
    {
        return self::CACHE_PREFIX.$level->value.':'.($id ?? 'all');
    }

    private function assertScope(SettingLevel $level, ?int $scopeId): void
    {
        if (($level === SettingLevel::Global) !== ($scopeId === null)) {
            throw new \InvalidArgumentException(
                "Level [{$level->value}] ".($scopeId === null ? 'needs a scope id.' : 'takes no scope id.'),
            );
        }
    }
}

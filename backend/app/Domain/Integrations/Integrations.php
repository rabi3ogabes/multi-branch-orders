<?php

namespace App\Domain\Integrations;

use App\Domain\Integrations\Models\Integration;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Puts the active providers' settings in place of the server's own.
 *
 * Runs once per request and before every queued job, so a provider saved in
 * the admin reaches the queue workers without a restart. The active rows are
 * cached still encrypted; they are only decrypted when they changed. Keys a
 * provider set are put back to the server's values when it is switched off
 * or deleted.
 */
final class Integrations
{
    private const CACHE_KEY = 'integrations.active';

    /**
     * What the server had for every key a provider has set, before it did.
     *
     * @var array<string, mixed>
     */
    private array $baseline = [];

    private ?string $applied = null;

    public function __construct(private readonly Config $config) {}

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function apply(): void
    {
        $rows = $this->activeRows();
        $fingerprint = md5(serialize($rows));
        if ($fingerprint === $this->applied) {
            return;
        }

        foreach ($this->baseline as $key => $value) {
            $this->config->set($key, $value);
        }

        foreach ($rows as $row) {
            $driver = IntegrationDrivers::find($row['driver']);
            $settings = $this->decrypt($row['settings']);
            if ($driver === null || $settings === null) {
                continue;
            }
            foreach ($driver->config($settings) as $key => $value) {
                if (! array_key_exists($key, $this->baseline)) {
                    $this->baseline[$key] = $this->config->get($key);
                }
                $this->config->set($key, $value);
            }
        }

        $this->applied = $fingerprint;

        // Mailers already built keep their old transport.
        if (app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
        }
    }

    /** Runs [$integration]'s connection check and keeps the outcome on it. */
    public function check(Integration $integration, ?string $recipient = null): CheckResult
    {
        $driver = $integration->driverInstance();
        $result = $driver === null
            ? CheckResult::failed(__('integrations.check.unknown_driver'))
            : $driver->check($integration->settings, $recipient);

        $integration->forceFill([
            'checked_at' => now(),
            'check_ok' => $result->ok,
            'check_message' => $result->message,
        ])->saveQuietly();

        return $result;
    }

    /** @return list<array{driver: string, settings: string}> */
    private function activeRows(): array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached)) {
                return self::rows($cached);
            }

            $rows = [];
            foreach (Integration::query()->where('is_active', true)->orderBy('id')->get() as $integration) {
                $raw = $integration->getRawOriginal('settings');
                if (is_string($raw)) {
                    $rows[] = ['driver' => $integration->driver, 'settings' => $raw];
                }
            }
            Cache::forever(self::CACHE_KEY, $rows);

            return $rows;
        } catch (Throwable) {
            // No database or cache yet (a build step, a fresh install before
            // migrating): the server's own settings stay.
            return [];
        }
    }

    /**
     * @param  array<mixed>  $cached
     * @return list<array{driver: string, settings: string}>
     */
    private static function rows(array $cached): array
    {
        $rows = [];
        foreach ($cached as $row) {
            if (is_array($row) && is_string($row['driver'] ?? null) && is_string($row['settings'] ?? null)) {
                $rows[] = ['driver' => $row['driver'], 'settings' => $row['settings']];
            }
        }

        return $rows;
    }

    /** @return array<string, mixed>|null */
    private function decrypt(string $raw): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString($raw), true);
        } catch (Throwable) {
            return null;
        }

        return is_array($data) ? $data : null;
    }
}

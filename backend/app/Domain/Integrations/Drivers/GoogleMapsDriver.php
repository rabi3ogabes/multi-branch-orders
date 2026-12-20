<?php

namespace App\Domain\Integrations\Drivers;

use App\Domain\Integrations\CheckResult;
use App\Domain\Integrations\Field;
use App\Domain\Integrations\IntegrationChannel;
use App\Domain\Maps\MapTiles;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Google Maps for the admin's and the apps' maps (Map Tiles API). Without an
 * active Maps provider every map stays on OpenStreetMap.
 */
final class GoogleMapsDriver implements IntegrationDriver
{
    public const TILE_SESSION_URL = 'https://tile.googleapis.com/v1/createSession';

    public function key(): string
    {
        return 'google_maps';
    }

    public function channel(): IntegrationChannel
    {
        return IntegrationChannel::Maps;
    }

    public function fields(): array
    {
        return [
            new Field('api_key', Field::SECRET, required: true, help: true),
            new Field('map_type', Field::SELECT, required: true, default: 'roadmap', options: ['roadmap' => 'roadmap', 'satellite' => 'satellite', 'terrain' => 'terrain']),
        ];
    }

    public function config(array $settings): array
    {
        return [
            'platform.maps.provider' => 'google',
            'platform.maps.google.api_key' => (string) ($settings['api_key'] ?? ''),
            'platform.maps.google.map_type' => (string) ($settings['map_type'] ?? 'roadmap'),
        ];
    }

    public function check(array $settings, ?string $recipient = null): CheckResult
    {
        try {
            $response = Http::acceptJson()->timeout(10)
                ->withHeaders(['Referer' => MapTiles::referer()])
                ->post(
                    self::TILE_SESSION_URL.'?key='.rawurlencode((string) ($settings['api_key'] ?? '')),
                    MapTiles::sessionBody((string) ($settings['map_type'] ?? 'roadmap'), 'en'),
                );
        } catch (Throwable $e) {
            return CheckResult::failed(__('integrations.check.failed', ['reason' => $e->getMessage()]));
        }

        if (! $response->successful() || ! is_string($response->json('session'))) {
            $reason = $response->json('error.message') ?? 'HTTP '.$response->status();

            return CheckResult::failed(__('integrations.check.failed', ['reason' => $reason]));
        }

        return CheckResult::ok(__('integrations.check.maps_ok'));
    }

    public function checkNeedsRecipient(): bool
    {
        return false;
    }
}

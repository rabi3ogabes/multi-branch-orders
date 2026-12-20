<?php

namespace App\Domain\Integrations;

use App\Domain\Integrations\Drivers\FirebaseDriver;
use App\Domain\Integrations\Drivers\GoogleMapsDriver;
use App\Domain\Integrations\Drivers\IntegrationDriver;
use App\Domain\Integrations\Drivers\SmtpDriver;
use App\Domain\Integrations\Drivers\WhatsAppCloudDriver;

/**
 * Every kind of provider the admin can add.
 */
final class IntegrationDrivers
{
    /** @var list<class-string<IntegrationDriver>> */
    private const DRIVERS = [
        SmtpDriver::class,
        FirebaseDriver::class,
        WhatsAppCloudDriver::class,
        GoogleMapsDriver::class,
    ];

    /** @return list<IntegrationDriver> */
    public static function all(): array
    {
        return array_map(fn (string $class) => app($class), self::DRIVERS);
    }

    public static function find(?string $key): ?IntegrationDriver
    {
        foreach (self::all() as $driver) {
            if ($driver->key() === $key) {
                return $driver;
            }
        }

        return null;
    }

    /** @return list<IntegrationDriver> */
    public static function forChannel(IntegrationChannel $channel): array
    {
        return array_values(array_filter(self::all(), fn (IntegrationDriver $d) => $d->channel() === $channel));
    }

    /** @return array<string, string> key => label */
    public static function options(?IntegrationChannel $channel): array
    {
        $drivers = $channel === null ? self::all() : self::forChannel($channel);
        $options = [];
        foreach ($drivers as $driver) {
            $options[$driver->key()] = __('integrations.drivers.'.$driver->key());
        }

        return $options;
    }
}

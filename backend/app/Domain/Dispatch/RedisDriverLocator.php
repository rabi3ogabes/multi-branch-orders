<?php

namespace App\Domain\Dispatch;

use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use Carbon\CarbonImmutable;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Redis\RedisManager;
use Predis\Client as PredisClient;

/**
 * Redis GEO set per company (`drivers:geo:{companyId}`): GEOADD on every
 * location, GEOSEARCH … BYRADIUS … ASC WITHDIST to find drivers. The set
 * holds positions only; status and "seen within 90 s" are checked against
 * the drivers table for the few members found.
 */
final class RedisDriverLocator implements DriverLocator
{
    public function __construct(private readonly RedisManager $redis) {}

    public static function key(int $companyId): string
    {
        return 'drivers:geo:'.$companyId;
    }

    public function update(Driver $driver, float $lat, float $lng): void
    {
        $this->raw(['GEOADD', self::key($driver->company_id), (string) $lng, (string) $lat, (string) $driver->id]);
    }

    public function remove(Driver $driver): void
    {
        $this->raw(['ZREM', self::key($driver->company_id), (string) $driver->id]);
    }

    public function nearby(int $companyId, float $lat, float $lng, float $radiusKm, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $reply = $this->raw([
            'GEOSEARCH', self::key($companyId),
            'FROMLONLAT', (string) $lng, (string) $lat,
            'BYRADIUS', (string) $radiusKm, 'km',
            'ASC', 'WITHDIST',
        ]);

        $distances = [];
        foreach (is_array($reply) ? $reply : [] as $row) {
            if (is_array($row) && isset($row[0], $row[1])) {
                $distances[(int) $row[0]] = round((float) $row[1], 3);
            }
        }
        if ($distances === []) {
            return [];
        }

        $live = Driver::withoutGlobalScopes()
            ->whereIn('id', array_keys($distances))
            ->where('company_id', $companyId)
            ->where('active', true)
            ->whereIn('status', DriverStatus::locatable())
            ->where('last_seen_at', '>=', $now->subSeconds(LocatorWindow::seconds()))
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $found = [];
        foreach ($distances as $driverId => $km) {
            if (in_array($driverId, $live, true)) {
                $found[] = ['driver_id' => $driverId, 'distance_km' => $km];
            }
        }

        return $found;
    }

    /**
     * Raw commands, so the GEO arguments reach Redis as written whatever the
     * client (predis or phpredis) and without the client's key prefixing.
     *
     * @param  list<string>  $command
     */
    private function raw(array $command): mixed
    {
        /** @var Connection $connection */
        $connection = $this->redis->connection();
        $client = $connection->client();

        if ($client instanceof PredisClient) {
            return $client->executeRaw($command);
        }

        if (is_object($client) && method_exists($client, 'rawCommand')) {
            return $client->rawCommand(...$command);
        }

        throw new \RuntimeException('The Redis client supports neither executeRaw nor rawCommand.');
    }
}

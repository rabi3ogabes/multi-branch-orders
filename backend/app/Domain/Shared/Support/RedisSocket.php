<?php

namespace App\Domain\Shared\Support;

/**
 * Reads a Redis address that points at a unix socket, the form a host gives
 * when Redis runs on the same server: `unix://:password@/run/redis.sock?db=0`.
 *
 * Laravel's own URL parser only knows network addresses and stops at this one
 * ("The database configuration URL is malformed"). A network address
 * (`redis://host:6379`) is left to it: nothing is returned here. The `db` of
 * the address is ignored, as each connection in config/database.php names its
 * own database.
 */
final class RedisSocket
{
    /**
     * Connection settings to lay over a Redis connection in config/database.php.
     *
     * @return array<string, string|int|null>
     */
    public static function settings(mixed $url, mixed $client): array
    {
        if (! is_string($url) || preg_match('#^unix://(?:(?<user>[^:@/]*)(?::(?<pass>[^@]*))?@)?(?<path>/[^?]+)#i', $url, $parts) !== 1) {
            return [];
        }

        $user = rawurldecode($parts['user']);
        $password = rawurldecode($parts['pass']);

        return [
            'url' => null,
            'username' => $user === '' ? null : $user,
            'password' => $password === '' ? null : $password,
            // phpredis takes the socket as a host with port 0, Predis as a path.
            ...($client === 'predis'
                ? ['scheme' => 'unix', 'path' => $parts['path']]
                : ['host' => $parts['path'], 'port' => 0]),
        ];
    }
}

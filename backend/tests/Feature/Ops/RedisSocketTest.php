<?php

use App\Domain\Shared\Support\RedisSocket;
use Illuminate\Redis\RedisManager;

const SOCKET_URL = 'unix://:s%40cr%2Fet@/run/redis-site/redis-server.sock?db=0';

/** config/database.php as it reads with these environment variables. */
function redisConfig(array $env): array
{
    $before = [];
    foreach ($env as $key => $value) {
        $before[$key] = $_SERVER[$key] ?? null;
        $_SERVER[$key] = $value;
    }

    try {
        return (require config_path('database.php'))['redis'];
    } finally {
        foreach ($before as $key => $value) {
            if ($value === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $value;
            }
        }
    }
}

it('connects Predis to a socket address, each connection on its own database', function () {
    $redis = new RedisManager(app(), 'predis', redisConfig(['REDIS_URL' => SOCKET_URL, 'REDIS_CLIENT' => 'predis']));

    foreach (['default' => 0, 'cache' => 1] as $name => $database) {
        $parameters = $redis->connection($name)->client()->getConnection()->getParameters();

        expect($parameters->scheme)->toBe('unix')
            ->and($parameters->path)->toBe('/run/redis-site/redis-server.sock')
            ->and($parameters->password)->toBe('s@cr/et')
            ->and((int) $parameters->database)->toBe($database);
    }
});

it('gives phpredis the socket as a host without a port', function () {
    $config = redisConfig(['REDIS_URL' => SOCKET_URL, 'REDIS_CLIENT' => 'phpredis'])['cache'];

    expect($config)->toMatchArray(['url' => null, 'host' => '/run/redis-site/redis-server.sock', 'port' => 0, 'password' => 's@cr/et'])
        ->and($config)->not->toHaveKey('scheme');
});

it('leaves network addresses to Laravel', function (mixed $url) {
    expect(RedisSocket::settings($url, 'predis'))->toBe([]);
})->with(['redis://:secret@10.0.0.5:6380/2', 'tls://cache.example.com:6379', '', null]);

it('reads a socket address with a user, or with no password', function () {
    expect(RedisSocket::settings('unix://app:pw@/run/r.sock', 'predis'))
        ->toMatchArray(['username' => 'app', 'password' => 'pw', 'path' => '/run/r.sock'])
        ->and(RedisSocket::settings('unix:///run/r.sock', 'predis'))
        ->toMatchArray(['username' => null, 'password' => null, 'path' => '/run/r.sock']);
});

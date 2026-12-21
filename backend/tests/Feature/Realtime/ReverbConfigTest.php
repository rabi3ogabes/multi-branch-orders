<?php

it('signs with the key the apps are built with, and Reverb accepts that key', function () {
    expect(config('broadcasting.connections.reverb.key'))
        ->toBe(config('reverb.apps.apps.0.key'))
        // AppEnv.reverbAppKey's default in packages/core: the APKs and the web app use it.
        ->toBe('multibrand-key');
});

it('publishes events to Reverb on this machine, not through the public address', function () {
    expect(config('broadcasting.connections.reverb.options'))
        ->toMatchArray(['host' => '127.0.0.1', 'scheme' => 'http', 'useTLS' => false])
        ->and(config('broadcasting.connections.reverb.options.port'))
        ->toEqual(config('reverb.servers.reverb.port'));
});

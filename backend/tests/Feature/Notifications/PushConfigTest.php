<?php

use App\Domain\Integrations\Drivers\FirebaseDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function firebaseConfigured(): void
{
    config([
        'platform.push.driver' => 'fcm',
        'platform.push.fcm.project_id' => 'sufra-prod',
        'platform.push.web.api_key' => 'AIza-web',
        'platform.push.web.project_id' => 'sufra-prod',
        'platform.push.web.sender_id' => '123456789',
        'platform.push.web.app_id' => '1:123456789:web:abc',
        'platform.push.web.vapid_key' => 'BVapid',
        'platform.push.android.api_key' => null,
        'platform.push.android.apps.driver' => '1:123456789:android:def',
        'platform.push.android.apps.restaurant' => null,
    ]);
}

it('keeps push off while Firebase is not set up', function () {
    $this->getJson('/api/v1/push-config?app=customer&platform=web')
        ->assertOk()
        ->assertExactJson(['data' => ['enabled' => false]]);
});

it('gives the web app its Firebase values and push key', function () {
    firebaseConfigured();

    $this->getJson('/api/v1/push-config?app=customer&platform=web')
        ->assertOk()
        ->assertExactJson(['data' => [
            'enabled' => true,
            'api_key' => 'AIza-web',
            'app_id' => '1:123456789:web:abc',
            'sender_id' => '123456789',
            'project_id' => 'sufra-prod',
            'vapid_key' => 'BVapid',
        ]]);
});

it('gives each phone app its own Android app ID, the sender read from it', function () {
    firebaseConfigured();

    $this->getJson('/api/v1/push-config?app=driver&platform=android')
        ->assertOk()
        ->assertJsonPath('data.enabled', true)
        ->assertJsonPath('data.app_id', '1:123456789:android:def')
        ->assertJsonPath('data.sender_id', '123456789')
        ->assertJsonPath('data.api_key', 'AIza-web')
        ->assertJsonPath('data.project_id', 'sufra-prod');

    // No app ID for the restaurant app yet, and a malformed one counts as none.
    $this->getJson('/api/v1/push-config?app=restaurant&platform=android')->assertJsonPath('data.enabled', false);
    config(['platform.push.android.apps.restaurant' => 'not-an-app-id']);
    $this->getJson('/api/v1/push-config?app=restaurant&platform=android')->assertJsonPath('data.enabled', false);
});

it('prefers the Android key when one is saved', function () {
    firebaseConfigured();
    config(['platform.push.android.api_key' => 'AIza-android']);

    $this->getJson('/api/v1/push-config?app=driver&platform=android')->assertJsonPath('data.api_key', 'AIza-android');
});

it('turns the saved Android app IDs into config', function () {
    $driver = new FirebaseDriver(app('cache.store'));

    expect($driver->config(['service_account' => '{}', 'android_app_driver' => '1:1:android:x', 'android_api_key' => 'k']))
        ->toMatchArray(['platform.push.android.apps.driver' => '1:1:android:x', 'platform.push.android.api_key' => 'k']);
});

it('refuses an unknown app or platform', function () {
    $this->getJson('/api/v1/push-config?app=admin&platform=web')->assertUnprocessable();
    $this->getJson('/api/v1/push-config?app=driver&platform=ios')->assertUnprocessable();
});

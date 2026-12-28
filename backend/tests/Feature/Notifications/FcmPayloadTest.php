<?php

use App\Domain\Notifications\Push\FcmPushSender;
use App\Domain\Notifications\Push\LogPushSender;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushNotification;
use App\Domain\Notifications\Push\PushTopics;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $config = tempnam(sys_get_temp_dir(), 'cnf');
    file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n");
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $config]);
    openssl_pkey_export($key, $pem, null, ['config' => $config]);
    $this->credentials = tempnam(sys_get_temp_dir(), 'fcm');
    file_put_contents($this->credentials, json_encode([
        'type' => 'service_account', 'client_email' => 'push@demo.iam.gserviceaccount.com',
        'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token',
    ]));
    @unlink($config);

    config(['app.url' => 'https://order.example.com']);
    $this->sender = new FcmPushSender(cache()->store(), 'demo', $this->credentials);
});

afterEach(fn () => @unlink($this->credentials));

/** @return array<string, mixed> the `message` of the one FCM send */
function sentFcmMessage(): array
{
    $sent = Http::recorded(fn (Request $r) => str_contains($r->url(), 'fcm.googleapis.com'))->values();
    expect($sent)->toHaveCount(1);

    return json_decode($sent[0][0]->body(), true)['message'];
}

it('sends a localized notification with android, apns and webpush blocks', function () {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3599]),
        'fcm.googleapis.com/*' => Http::response(['name' => 'projects/demo/messages/1']),
    ]);

    $message = new PushMessage(
        ['type' => 'order.status', 'order_id' => '7', 'order_code' => 'K7Q4MZ', 'status' => 'accepted', 'link' => '/orders/K7Q4MZ'],
        true,
        new PushNotification('تم تأكيد طلبك #K7Q4MZ', 'من المتوقع أن يصلك قرابة 19:45.'),
        '/orders/K7Q4MZ',
        'order-K7Q4MZ',
    );

    expect($this->sender->send($message, ['live']))->toBe([]);

    expect(sentFcmMessage())->toBe([
        'token' => 'live',
        'notification' => ['title' => 'تم تأكيد طلبك #K7Q4MZ', 'body' => 'من المتوقع أن يصلك قرابة 19:45.'],
        'data' => ['type' => 'order.status', 'order_id' => '7', 'order_code' => 'K7Q4MZ', 'status' => 'accepted', 'link' => '/orders/K7Q4MZ'],
        'android' => [
            'priority' => 'HIGH',
            'notification' => ['sound' => 'default', 'tag' => 'order-K7Q4MZ'],
            'collapse_key' => 'order-K7Q4MZ',
        ],
        'apns' => [
            'headers' => ['apns-priority' => '10', 'apns-push-type' => 'alert', 'apns-collapse-id' => 'order-K7Q4MZ'],
            'payload' => ['aps' => [
                'alert' => ['title' => 'تم تأكيد طلبك #K7Q4MZ', 'body' => 'من المتوقع أن يصلك قرابة 19:45.'],
                'sound' => 'default',
            ]],
        ],
        'webpush' => [
            'headers' => ['Urgency' => 'high'],
            'notification' => [
                'title' => 'تم تأكيد طلبك #K7Q4MZ',
                'body' => 'من المتوقع أن يصلك قرابة 19:45.',
                'icon' => '/icons/Icon-192.png',
                'tag' => 'order-K7Q4MZ',
            ],
            'fcm_options' => ['link' => 'https://order.example.com/orders/K7Q4MZ'],
        ],
    ]);
});

it('puts an offer on the Android channel for offers', function () {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3599]),
        'fcm.googleapis.com/*' => Http::response(['name' => 'projects/demo/messages/1']),
    ]);

    $this->sender->send(new PushMessage(['type' => 'marketing'], true, new PushNotification('Hi', 'Two for one'), channel: 'offers'), ['live']);

    expect(sentFcmMessage()['android']['notification'])->toBe(['sound' => 'default', 'channel_id' => 'offers']);
});

it('keeps data-only pushes exactly as before (background delivery)', function () {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3599]),
        'fcm.googleapis.com/*' => Http::response(['name' => 'projects/demo/messages/1']),
    ]);

    $this->sender->send(new PushMessage(['type' => 'order.new', 'order_code' => 'K7Q4MZ'], false), ['tablet']);

    expect(sentFcmMessage())->toBe([
        'token' => 'tablet',
        'data' => ['type' => 'order.new', 'order_code' => 'K7Q4MZ'],
        'android' => ['priority' => 'NORMAL'],
        'apns' => [
            'headers' => ['apns-priority' => '5', 'apns-push-type' => 'background'],
            'payload' => ['aps' => ['content-available' => 1]],
        ],
    ]);
});

it('keeps absolute links as they are', function () {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3599]),
        'fcm.googleapis.com/*' => Http::response(['name' => 'projects/demo/messages/1']),
    ]);

    $this->sender->send(new PushMessage(['type' => 'x'], true, new PushNotification('T', 'B'), 'https://other.example.com/t/K7Q4MZ?k=abc'), ['live']);

    expect(sentFcmMessage()['webpush']['fcm_options']['link'])->toBe('https://other.example.com/t/K7Q4MZ?k=abc')
        ->and(sentFcmMessage()['android'])->not->toHaveKey('collapse_key');
});

it('manages topics through the Instance ID batch API and reports dead tokens', function () {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3599]),
        'iid.googleapis.com/iid/v1:batchAdd' => Http::response(['results' => [[], ['error' => 'NOT_FOUND'], []]]),
        'iid.googleapis.com/iid/v1:batchRemove' => Http::response(['results' => [[]]]),
    ]);

    expect($this->sender->subscribe('brand_3', ['a', 'b', 'c']))->toBe(['b'])
        ->and($this->sender->unsubscribe('brand_3', ['a']))->toBe([])
        ->and($this->sender->subscribe('brand_3', []))->toBe([]);

    Http::assertSent(fn (Request $r) => $r->url() === 'https://iid.googleapis.com/iid/v1:batchAdd'
        && $r->hasHeader('Authorization', 'Bearer ya29.test')
        && $r->hasHeader('access_token_auth', 'true')
        && $r['to'] === '/topics/brand_3'
        && $r['registration_tokens'] === ['a', 'b', 'c']);
    Http::assertSent(fn (Request $r) => $r->url() === 'https://iid.googleapis.com/iid/v1:batchRemove' && $r['registration_tokens'] === ['a']);
});

it('binds topic management to the configured push driver', function () {
    config(['platform.push.driver' => 'log']);
    expect(app(PushTopics::class))->toBeInstanceOf(LogPushSender::class);

    config(['platform.push.driver' => 'fcm', 'platform.push.fcm.project_id' => 'demo', 'platform.push.fcm.credentials' => '/nowhere.json']);
    expect(app(PushTopics::class))->toBeInstanceOf(FcmPushSender::class);
});

it('logs notification pushes and topic changes without whole tokens', function () {
    Log::spy();
    $log = new LogPushSender;

    $log->send(new PushMessage(['type' => 'order.status'], true, new PushNotification('Title', 'Body'), '/orders/K7Q4MZ'), ['abcdefghijklmnop']);
    $log->subscribe('area_4', ['abcdefghijklmnop']);

    Log::shouldHaveReceived('info')->with('push', Mockery::on(fn ($ctx) => $ctx['notification'] === ['title' => 'Title', 'body' => 'Body']
        && $ctx['link'] === '/orders/K7Q4MZ'
        && $ctx['tokens'] === ['abcdefgh…']));
    Log::shouldHaveReceived('info')->with('push.topic.subscribe', ['topic' => 'area_4', 'tokens' => ['abcdefgh…']]);
});

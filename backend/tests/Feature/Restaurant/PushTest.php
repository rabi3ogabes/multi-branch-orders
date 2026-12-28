<?php

use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Push\FcmPushSender;
use App\Domain\Notifications\Push\LogPushSender;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushSender;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

/** Records every push instead of sending it; reports chosen tokens as gone. */
final class FakePushSender implements PushSender
{
    /** @var list<array{data: array<string, string>, tokens: list<string>, high: bool}> */
    public array $sent = [];

    /** @param list<string> $gone */
    public function __construct(public array $gone = []) {}

    public function send(PushMessage $message, array $tokens): array
    {
        $this->sent[] = ['data' => $message->data, 'tokens' => $tokens, 'high' => $message->highPriority];

        return array_values(array_intersect($tokens, $this->gone));
    }
}

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->push = new FakePushSender(['gone-token']);
    $this->app->instance(PushSender::class, $this->push);

    $device = fn (User $user, string $token, string $app = 'restaurant', string $locale = 'en') => Device::query()->create([
        'user_id' => $user->id, 'fcm_token' => $token, 'platform' => 'android', 'app' => $app, 'locale' => $locale,
    ]);
    $device($this->kit->northStaff, 'north-tablet');
    $device($this->kit->northStaff, 'gone-token');
    $this->northManager = $this->kit->manager($this->kit->north);
    $device($this->northManager, 'north-manager-phone', 'restaurant', 'ar');
    $device($this->kit->southStaff, 'south-tablet');
    $device($this->kit->customer, 'customer-phone', 'customer');

    $this->place = function (): Order {
        $code = $this->actingAsApp($this->kit->customer, 'customer')
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/orders', $this->kit->delivery())
            ->assertCreated()->json('data.code');

        return Order::query()->where('code', $code)->sole();
    };
});

it('rings every restaurant device of the branch’s staff when an order arrives', function () {
    $order = ($this->place)();

    expect($this->push->sent)->toHaveCount(2);
    $byLocale = collect($this->push->sent)->keyBy(fn ($s) => $s['tokens'][0] === 'north-manager-phone' ? 'ar' : 'en');

    expect($byLocale['en']['tokens'])->toEqualCanonicalizing(['north-tablet', 'gone-token'])
        ->and($byLocale['en']['high'])->toBeTrue()
        ->and($byLocale['en']['data'])->toBe([
            'type' => 'order.new',
            'order_code' => $order->code,
            'branch_id' => (string) $this->kit->north->id,
            'level' => '0',
            'title' => "New order #{$order->code}",
            'body' => '2 items · SAR 69.00',
        ])
        ->and($byLocale['ar']['tokens'])->toBe(['north-manager-phone'])
        ->and($byLocale['ar']['data']['title'])->toBe("طلب جديد #{$order->code}")
        ->and($byLocale['ar']['data']['body'])->toBe('صنفان · SAR 69.00');

    $all = collect($this->push->sent)->flatMap(fn ($s) => $s['tokens'])->all();
    expect($all)->not->toContain('south-tablet')->not->toContain('customer-phone');
});

it('forgets tokens the push service reports as gone', function () {
    ($this->place)();

    expect(Device::query()->where('fcm_token', 'gone-token')->exists())->toBeFalse()
        ->and(Device::query()->where('fcm_token', 'north-tablet')->exists())->toBeTrue();
});

it('rings again on escalation and stops the alarm on cancellation', function () {
    $order = ($this->place)();
    $this->push->sent = [];

    app(OrderStateMachine::class)->escalate($order, 1, 60);
    app(OrderStateMachine::class)->escalate($order, 2, 120);
    $this->actingAsApp($this->kit->customer, 'customer')->postJson("/api/v1/orders/{$order->code}/cancel")->assertOk();

    $en = collect($this->push->sent)->filter(fn ($s) => in_array('north-tablet', $s['tokens'], true))->pluck('data')->values();
    expect($en->pluck('type')->all())->toBe(['order.escalated', 'order.escalated', 'order.cancelled'])
        ->and($en->pluck('level')->all())->toBe(['1', '2', '0'])
        ->and($en[0]['title'])->toBe("Order #{$order->code} is still waiting")
        ->and($en[2]['title'])->toBe("Order #{$order->code} was cancelled");
});

it('stops the ringing on every device of the branch once someone accepts', function () {
    $order = ($this->place)();
    $this->push->sent = [];

    app(OrderStateMachine::class)->transition($order, OrderStatus::Accepted, Actor::staff($this->kit->northStaff));

    // The other devices only stop ringing; the customer hears that it was confirmed.
    $types = collect($this->push->sent)->flatMap(fn ($s) => array_fill_keys($s['tokens'], $s['data']['type']))->all();
    expect($types)->toEqualCanonicalizing([
        'north-tablet' => 'order.cancelled',
        'north-manager-phone' => 'order.cancelled',
        'customer-phone' => 'order.status',
    ]);

    // Cooking is nothing to wake a tablet for.
    $this->push->sent = [];
    app(OrderStateMachine::class)->transition($order, OrderStatus::Preparing, Actor::staff($this->kit->northStaff));
    expect(collect($this->push->sent)->flatMap(fn ($s) => $s['tokens'])->all())->not->toContain('north-tablet');
});

it('tells the branch about an order it accepted automatically, without an alarm', function () {
    $this->kit->north->update(['auto_accept' => true]);
    $order = ($this->place)();

    $en = collect($this->push->sent)->filter(fn ($s) => in_array('north-tablet', $s['tokens'], true))->pluck('data')->values();
    expect($en->pluck('type')->all())->toBe(['order.auto_accepted'])
        ->and($en[0]['order_code'])->toBe($order->code)
        ->and($en[0]['title'])->toBe("New order #{$order->code} · accepted automatically")
        ->and($en[0]['body'])->toBe('2 items · SAR 69.00');
    $ar = collect($this->push->sent)->first(fn ($s) => $s['tokens'] === ['north-manager-phone']);
    expect($ar['data']['title'])->toBe("طلب جديد #{$order->code} · قُبل تلقائيًا");
});

it('moves the alarm when an order is rerouted', function () {
    $order = ($this->place)();
    $this->push->sent = [];

    app(OrderStateMachine::class)->reroute($order, $this->kit->south, 12, 30, Actor::system());

    $byToken = collect($this->push->sent)->mapWithKeys(fn ($s) => [$s['tokens'][0] => $s['data']]);
    expect($byToken['south-tablet']['type'])->toBe('order.new')
        ->and($byToken['south-tablet']['branch_id'])->toBe((string) $this->kit->south->id)
        ->and(collect($this->push->sent)->first(fn ($s) => in_array('north-tablet', $s['tokens'], true))['data']['type'])->toBe('order.cancelled');
});

it('picks the driver from config', function () {
    $this->app->forgetInstance(PushSender::class);

    config(['platform.push.driver' => 'log']);
    expect(app(PushSender::class))->toBeInstanceOf(LogPushSender::class);

    config(['platform.push.driver' => 'fcm', 'platform.push.fcm.project_id' => 'demo', 'platform.push.fcm.credentials' => '/nowhere.json']);
    expect(app(PushSender::class))->toBeInstanceOf(FcmPushSender::class);
});

it('sends through FCM HTTP v1 with a signed service-account token', function () {
    $config = tempnam(sys_get_temp_dir(), 'cnf');
    file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n");
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $config]);
    openssl_pkey_export($key, $pem, null, ['config' => $config]);
    $public = openssl_pkey_get_details($key)['key'];
    $credentials = tempnam(sys_get_temp_dir(), 'fcm');
    file_put_contents($credentials, json_encode([
        'type' => 'service_account', 'client_email' => 'push@demo.iam.gserviceaccount.com',
        'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token',
    ]));

    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3599]),
        'fcm.googleapis.com/*' => function (Request $request) {
            return $request['message']['token'] === 'dead'
                ? Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                : Http::response(['name' => 'projects/demo/messages/1']);
        },
    ]);

    $sender = new FcmPushSender(cache()->store(), 'demo', $credentials);
    $message = new PushMessage(['type' => 'order.new', 'order_code' => 'K7Q4MZ']);

    expect($sender->send($message, ['live', 'dead']))->toBe(['dead'])
        ->and($sender->send($message, ['live']))->toBe([]);

    // One token exchange (then cached), three sends.
    Http::assertSentCount(4);
    Http::assertSent(function (Request $request) use ($public) {
        if ($request->url() !== 'https://oauth2.googleapis.com/token') {
            return false;
        }
        [$header, $claims, $signature] = explode('.', $request['assertion']);
        $decode = fn (string $part) => base64_decode(strtr($part, '-_', '+/'));
        $payload = json_decode($decode($claims), true);

        return $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
            && json_decode($decode($header), true) === ['alg' => 'RS256', 'typ' => 'JWT']
            && $payload['iss'] === 'push@demo.iam.gserviceaccount.com'
            && $payload['scope'] === 'https://www.googleapis.com/auth/firebase.messaging'
            && openssl_verify("{$header}.{$claims}", $decode($signature), $public, OPENSSL_ALGO_SHA256) === 1;
    });
    Http::assertSent(fn (Request $request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/demo/messages:send'
        && $request->hasHeader('Authorization', 'Bearer ya29.test')
        && json_decode($request->body(), true)['message']['data'] === ['type' => 'order.new', 'order_code' => 'K7Q4MZ']
        && $request['message']['android']['priority'] === 'HIGH'
        && $request['message']['apns']['headers']['apns-priority'] === '10');

    @unlink($config);
    @unlink($credentials);
});

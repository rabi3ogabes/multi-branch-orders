<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Phones\BranchPhones;
use App\Domain\Branches\Phones\PhoneState;
use App\Domain\Identity\DeviceRegistry;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\BranchOrderPush;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushSender;
use App\Domain\Orders\Models\Order;
use App\Filament\Widgets\BranchPhonesPanel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\World;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC'));
    config(['platform.restaurant_app.min_version' => '1.0.94']);
    Filament::setCurrentPanel('admin');
    $this->world = World::build();

    // A phone signs in: its sign-in, used $usedMinutesAgo, and (unless it
    // blocked them) its address for order alerts.
    $this->signIn = function (User $user, ?string $version, int $usedMinutesAgo = 0, bool $alerts = true, string $app = 'restaurant'): int {
        $token = $user->createToken("$app app (android)", ["app:$app"])->accessToken;
        $token->forceFill(['last_used_at' => now()->subMinutes($usedMinutesAgo)])->save();
        if ($alerts) {
            $device = app(DeviceRegistry::class)->register($user, 'fcm-'.Str::random(10), 'android', $app, (int) $token->getKey(), $version, 'en');
            $device->forceFill(['last_seen_at' => now()->subMinutes($usedMinutesAgo)])->save();
        }

        return (int) $token->getKey();
    };
    $this->phones = fn (string $branch): array => app(BranchPhones::class)->forBranches([$this->world->branches[$branch]->id])[$this->world->branches[$branch]->id];
});

it('knows whether a branch phone rings', function (?string $version, int $usedMinutesAgo, bool $alerts, PhoneState $state, bool $open) {
    ($this->signIn)($this->world->branchManager, $version, $usedMinutesAgo, $alerts);

    $phones = ($this->phones)('a1');

    expect($phones)->toHaveCount(1)
        ->and($phones[0]->state)->toBe($state)
        ->and($phones[0]->open)->toBe($open)
        ->and($phones[0]->userName)->toBe($this->world->branchManager->name);
})->with([
    'the app is open' => ['1.0.94', 1, true, PhoneState::Ready, true],
    'a newer app, closed for hours' => ['1.0.100', 300, true, PhoneState::Ready, false],
    'an older app' => ['1.0.93', 1, true, PhoneState::Outdated, true],
    'an app too old to say its version' => [null, 1, true, PhoneState::Outdated, true],
    'no order alerts' => ['1.0.94', 1, false, PhoneState::AppOnly, true],
    'not heard from for a day' => ['1.0.94', 24 * 60 + 1, true, PhoneState::Quiet, false],
]);

it('takes the sign-in\'s last use over the day the phone registered', function () {
    ($this->signIn)($this->world->branchManager, '1.0.94', 1);
    Device::query()->update(['last_seen_at' => now()->subDays(5)]);

    expect(($this->phones)('a1')[0]->state)->toBe(PhoneState::Ready);
});

it('counts one phone once when Firebase gave it a new address', function () {
    $tokenId = ($this->signIn)($this->world->branchManager, '1.0.93', 10);
    app(DeviceRegistry::class)->register($this->world->branchManager, 'fcm-new', 'android', 'restaurant', $tokenId, '1.0.94', 'en');

    expect(($this->phones)('a1'))->toHaveCount(1)
        ->and(($this->phones)('a1')[0]->version)->toBe('1.0.94');
});

it('leaves out signed-out phones, other apps and old sign-ins without alerts', function () {
    $tokenId = ($this->signIn)($this->world->branchManager, '1.0.94');
    app(DeviceRegistry::class)->forgetToken($tokenId);
    $this->world->branchManager->tokens()->delete();
    ($this->signIn)($this->world->branchManager, '1.0.94', app: 'driver');
    ($this->signIn)($this->world->branchManager, null, 25 * 60, alerts: false);

    expect(($this->phones)('a1'))->toBe([])
        ->and(PhoneState::best([]))->toBe(PhoneState::None);
});

it('shows exactly the phones a new order is sent to', function () {
    ($this->signIn)($this->world->branchManager, '1.0.94');
    ($this->signIn)($this->world->branchManager, '1.0.90', 60);
    ($this->signIn)($this->world->staff, '1.0.94');

    $sent = 0;
    $this->mock(PushSender::class)->shouldReceive('send')->andReturnUsing(function (PushMessage $message, array $tokens) use (&$sent): array {
        $sent += count($tokens);

        return [];
    });
    app(BranchOrderPush::class)->send(new Order(['code' => 'TEST94', 'total' => 1000, 'currency' => 'SAR']), $this->world->branches['a1']->id, BranchOrderPush::NEW);

    expect(($this->phones)('a1'))->toHaveCount($sent)
        ->and($sent)->toBe(2)
        ->and(($this->phones)('a1')[0]->version)->toBe('1.0.94');
});

it('shows HQ every branch, those without a phone first', function () {
    ($this->signIn)($this->world->branchManager, '1.0.94', 1);
    ($this->signIn)($this->world->staff, '0.1.0', 20);
    [$ready, $old, $none, $foreign] = [$this->world->branches['a1'], $this->world->branches['a2'], $this->world->branches['b1'], $this->world->branches['x1']];

    $this->actingAs($this->world->hq);

    Livewire::test(BranchPhonesPanel::class)
        ->assertOk()
        ->assertSeeInOrder([$none->name_en, __('admin_dashboard.phones.state.none'), $old->name_en, __('admin_dashboard.phones.state.outdated'), '0.1.0', $ready->name_en, __('admin_dashboard.phones.state.ready'), '1.0.94', __('admin_dashboard.phones.open_now')])
        ->assertSee(trans_choice('admin_dashboard.phones.attention', 3, ['count' => 3, 'total' => 4]))
        ->assertDontSee($foreign->name_en);
});

it('shows a brand manager only their own branches', function () {
    $this->actingAs($this->world->brandManager);

    Livewire::test(BranchPhonesPanel::class)
        ->assertOk()
        ->assertSee($this->world->branches['a1']->name_en)
        ->assertDontSee($this->world->branches['b1']->name_en);
});

it('is on the dashboard, in Arabic too, with the code that sets a phone up', function () {
    foreach (['en', 'ar'] as $locale) {
        $this->world->hq->forceFill(['locale' => $locale])->save();
        app()->setLocale($locale);

        $this->actingAs($this->world->hq->refresh())->get('/admin')
            ->assertOk()
            ->assertSeeLivewire(BranchPhonesPanel::class);
        Livewire::test(BranchPhonesPanel::class)
            ->assertSee(__('admin_dashboard.phones.heading', [], $locale))
            ->assertSee(__('admin_dashboard.phones.help.none', [], $locale))
            ->assertSee('releases/download/v1.0.94/sufra-restaurant-1.0.94.apk', false)
            ->assertSee('<svg', false);
    }
});

it('shows the branches past the first nine on request', function () {
    Branch::factory()->count(8)->for($this->world->brands['a'])->create();
    $this->actingAs($this->world->hq);

    Livewire::test(BranchPhonesPanel::class)
        ->assertViewHas('hidden', 3)
        ->assertSee(__('admin_dashboard.phones.show_all', ['count' => 12]))
        ->set('showAll', true)
        ->assertViewHas('hidden', 0)
        ->assertViewHas('rows', fn ($rows): bool => $rows->count() === 12);
});

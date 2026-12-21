<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Models\Coupon;
use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoBranchManagers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config(['platform.otp.fixed_code' => '123456']);
});

it('lists each app its demo accounts on a demo site', function () {
    $this->app->detectEnvironment(fn () => 'demo');

    $this->getJson('/api/v1/demo/accounts?app=driver')
        ->assertOk()
        ->assertJsonPath('data.code', '123456')
        ->assertJsonPath('data.accounts.0.phone', '+97455000005')
        ->assertJsonPath('data.accounts.0.role', 'driver')
        ->assertJsonCount(2, 'data.accounts');

    // The branch app: every branch's own account, named by brand and branch, then the brand manager.
    $restaurant = $this->getJson('/api/v1/demo/accounts?app=restaurant')
        ->assertOk()
        ->assertJsonCount(count(DemoBranchManagers::phones()) + 3, 'data.accounts')
        ->json('data.accounts');
    $branches = array_filter($restaurant, fn (array $account) => $account['branch'] !== null);
    expect(count($branches))->toBe(count(DemoBranchManagers::phones()) + 2)
        ->and(array_slice($restaurant, 0, count($branches)))->toBe(array_values($branches))
        ->and(collect($branches)->every(fn (array $account) => is_string($account['brand']) && $account['brand'] !== ''))->toBeTrue()
        ->and(end($restaurant))->toMatchArray(['role' => 'brand_manager', 'brand' => null, 'branch' => null]);

    $this->getJson('/api/v1/demo/accounts?app=customer')
        ->assertOk()
        ->assertJsonPath('data.accounts.0.phone', '+97455000007');
});

it('lists nothing outside a demo site', function () {
    $this->app->detectEnvironment(fn () => 'production');
    $this->getJson('/api/v1/demo/accounts?app=driver')->assertNotFound();

    $this->app->detectEnvironment(fn () => 'demo');
    config(['platform.otp.fixed_code' => null]);
    $this->getJson('/api/v1/demo/accounts?app=driver')->assertNotFound();
});

it('lets a demo account sign in again and again without the one-a-minute limit', function () {
    $this->app->detectEnvironment(fn () => 'demo');
    config(['platform.otp.driver' => 'log']);

    foreach (range(1, 3) as $attempt) {
        $this->postJson('/api/v1/auth/otp/request', ['phone' => '+97455000005', 'app' => 'driver', 'channel' => 'sms'])->assertSuccessful();
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '+97455000005', 'code' => '123456', 'app' => 'driver', 'device_name' => 'demo'])
            ->assertOk()
            ->assertJsonPath('data.user.phone', '+97455000005');
    }

    // Other numbers keep the normal limit.
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '+97433112233', 'app' => 'customer', 'channel' => 'sms'])->assertSuccessful();
    $this->postJson('/api/v1/auth/otp/request', ['phone' => '+97433112233', 'app' => 'customer', 'channel' => 'sms'])->assertStatus(429);
});

it('signs in to the admin panel with one press on a demo site', function () {
    $this->app->detectEnvironment(fn () => 'demo');

    Livewire::test(Login::class)
        ->assertSee('Demo accounts')
        ->call('demoLogin', 0)
        ->assertRedirect();

    expect(auth()->user()?->email)->toBe('hq@demo.test');
});

it('shows no demo buttons on the admin sign-in outside a demo site', function () {
    $this->app->detectEnvironment(fn () => 'production');

    Livewire::test(Login::class)
        ->assertDontSee('Demo accounts')
        ->call('demoLogin', 0)
        ->assertNoRedirect();

    expect(auth()->check())->toBeFalse();
});

it('never shows a customer\'s own or a hidden coupon as an offer', function () {
    $sara = User::where('phone', '+97455000007')->sole();
    $base = Coupon::where('code', 'WELCOME20')->sole()->replicate(['uses']);

    (clone $base)->fill(['code' => 'MINE1', 'customer_id' => Customer::for($sara)->id])->save();
    (clone $base)->fill(['code' => 'HIDDEN1', 'is_featured' => false])->save();
    (clone $base)->fill(['code' => 'OLD1', 'expires_at' => now()->subDay()])->save();

    $codes = collect($this->getJson('/api/v1/offers')->assertOk()->json('data'))->pluck('code');

    expect($codes->all())->toBe(['WELCOME20', 'ROMAFREE', 'KUMO2FOR1']);
});

it('shows the store offers on the website home, linked to their brand', function () {
    $this->get('/?lang=en')
        ->assertOk()
        ->assertSeeInOrder(['Offers for you', 'WELCOME20', 'ROMAFREE', 'KUMO2FOR1', 'Restaurants'])
        ->assertSee('Every restaurant')
        ->assertSee('href="'.url('b/pizza-roma').'?lang=en"', false);

    Coupon::where('code', 'ROMAFREE')->sole()->update(['is_featured' => false]);

    $this->get('/?lang=en')->assertOk()->assertDontSee('ROMAFREE');
});

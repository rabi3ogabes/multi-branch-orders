<?php

use App\Domain\Customers\Models\Address;
use App\Domain\Customers\Models\Customer;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Orders\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->address = Customer::for($this->kit->customer)->addresses()->create([
        'label' => 'Home', ...OrderKit::HOME, 'street' => 'Tahlia St', 'is_default' => true,
    ])->refresh();

    // A large burger with cheese and two fries, delivered to the saved address.
    $this->code = $this->actingAsApp($this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', [...$this->kit->delivery(), 'address_id' => $this->address->id, 'lat' => null, 'lng' => null])
        ->assertCreated()->json('data.code');
    $this->reorder = fn () => $this->actingAsApp($this->kit->customer, 'customer')->postJson("/api/v1/orders/{$this->code}/reorder");
});

it('rebuilds the cart of a past order', function () {
    ($this->reorder)()
        ->assertOk()
        ->assertExactJson(['data' => [
            'brand' => ['id' => $this->kit->brand->id, 'slug' => 'burger-house'],
            'branch_id' => $this->kit->north->id,
            'type' => 'delivery',
            'address_id' => $this->address->id,
            'items' => [
                ['product_id' => $this->kit->burger->id, 'quantity' => 1, 'option_ids' => [$this->kit->options['large']->id, $this->kit->options['cheese']->id], 'notes' => null],
                ['product_id' => $this->kit->fries->id, 'quantity' => 2, 'option_ids' => [], 'notes' => null],
            ],
            'unavailable' => [],
        ]]);
});

it('keeps the dishes and choices in the order they were added', function () {
    // The same rows stored last to first, as Postgres leaves them after changes.
    $rows = fn (string $table) => DB::table($table)->orderByDesc('id')->get()->map(fn (object $row): array => (array) $row)->all();
    [$items, $options] = [$rows('order_items'), $rows('order_item_options')];
    DB::table('order_items')->delete();
    DB::table('order_items')->insert($items);
    DB::table('order_item_options')->insert($options);
    // SQLite always reads by id, unless told to turn unordered reads around.
    $sqlite = DB::getDriverName() === 'sqlite';
    if ($sqlite) {
        DB::statement('PRAGMA reverse_unordered_selects = ON');
    }
    $response = ($this->reorder)();
    if ($sqlite) {
        DB::statement('PRAGMA reverse_unordered_selects = OFF');
    }

    $response->assertOk()
        ->assertJsonPath('data.items.*.product_id', [$this->kit->burger->id, $this->kit->fries->id])
        ->assertJsonPath('data.items.0.option_ids', [$this->kit->options['large']->id, $this->kit->options['cheese']->id]);
});

it('drops a removed optional choice and moves sold-out items aside', function () {
    $this->kit->options['cheese']->update(['is_active' => false]);
    BranchProduct::query()->create(['branch_id' => $this->kit->north->id, 'product_id' => $this->kit->fries->id, 'sold_out' => true, 'is_available' => true]);

    ($this->reorder)()
        ->assertOk()
        ->assertJsonPath('data.items', [
            ['product_id' => $this->kit->burger->id, 'quantity' => 1, 'option_ids' => [$this->kit->options['large']->id], 'notes' => null],
        ])
        ->assertJsonPath('data.unavailable', [
            ['name' => 'Classic Burger', 'reason' => 'option_removed'],
            ['name' => 'Fries', 'reason' => 'sold_out'],
        ]);
});

it('moves items whose product or required choice is gone to unavailable', function () {
    $this->kit->options['large']->update(['is_active' => false]);
    $this->kit->fries->update(['is_active' => false]);
    $this->address->delete();

    ($this->reorder)()
        ->assertOk()
        ->assertJsonPath('data.items', [])
        ->assertJsonPath('data.address_id', null)
        ->assertJsonPath('data.unavailable', [
            ['name' => 'Classic Burger', 'reason' => 'removed'],
            ['name' => 'Fries', 'reason' => 'removed'],
        ]);
});

it('lets only the customer reorder, from the customer app', function () {
    $this->actingAsApp($this->kit->otherCustomer, 'customer')->postJson("/api/v1/orders/{$this->code}/reorder")->assertForbidden();
    $this->actingAsApp($this->kit->customer, 'restaurant')->postJson("/api/v1/orders/{$this->code}/reorder")->assertForbidden();
    $this->actingAsApp($this->kit->customer, 'customer')->postJson('/api/v1/orders/NOPE99/reorder')->assertNotFound();

    expect(Order::query()->count())->toBe(1);
});

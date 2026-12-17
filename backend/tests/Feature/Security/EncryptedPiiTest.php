<?php

use App\Domain\Customers\Models\Address;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\Rating;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
});

it('stores personal free text encrypted and reads it back in clear', function () {
    $order = $this->kit->deliveryOrder($this->kit->north, overrides: ['notes' => 'Ring twice, baby sleeping']);
    $item = OrderItem::query()->create([
        'order_id' => $order->id, 'name_en' => 'Burger', 'name_ar' => 'برجر', 'unit_price' => 2500,
        'quantity' => 1, 'line_total' => 2500, 'prep_minutes' => 8, 'notes' => 'No onions, allergy',
    ]);
    $address = Address::query()->create([
        'customer_id' => Customer::for($this->kit->customer)->id, 'label' => 'Home', 'lat' => 24.7, 'lng' => 46.7,
        'street' => 'Tahlia St 12', 'directions' => 'Blue gate behind the mosque',
    ]);
    $rating = Rating::query()->create([
        'order_id' => $order->id, 'customer_id' => $order->customer_id, 'company_id' => $order->company_id,
        'branch_id' => $order->branch_id, 'food_stars' => 2, 'comment' => 'Cold fries',
    ]);

    $raw = fn (string $table, int $id, string $column): string => (string) DB::table($table)->where('id', $id)->value($column);

    foreach ([
        ['orders', $order->id, 'notes', 'Ring twice'],
        ['orders', $order->id, 'delivery_address', 'Tahlia'],
        ['order_items', $item->id, 'notes', 'onions'],
        ['addresses', $address->id, 'street', 'Tahlia'],
        ['addresses', $address->id, 'directions', 'Blue gate'],
        ['ratings', $rating->id, 'comment', 'Cold'],
    ] as [$table, $id, $column, $plain]) {
        expect($raw($table, $id, $column))->not->toContain($plain);
    }

    expect($order->refresh()->notes)->toBe('Ring twice, baby sleeping')
        ->and($order->delivery_address['directions'])->toBe('Gate 3')
        ->and($item->refresh()->notes)->toBe('No onions, allergy')
        ->and($address->refresh()->street)->toBe('Tahlia St 12')
        ->and($address->directions)->toBe('Blue gate behind the mosque')
        ->and($rating->refresh()->comment)->toBe('Cold fries');
});

it('keeps phone numbers in clear text, because sign-in and WhatsApp look people up by phone', function () {
    expect(DB::table('users')->where('id', $this->kit->customer->id)->value('phone'))->toBe($this->kit->customer->phone);
});

it('encrypts rows written before the migration and decrypts them again on rollback', function () {
    $migration = require database_path('migrations/2026_12_23_000100_encrypt_personal_free_text.php');
    $order = $this->kit->deliveryOrder($this->kit->north);

    $migration->down();
    DB::table('orders')->where('id', $order->id)->update(['notes' => 'Leave at the door', 'delivery_address' => '{"street":"King Fahd Rd"}']);

    $migration->up();
    $stored = (string) DB::table('orders')->where('id', $order->id)->value('notes');
    expect(Crypt::decryptString($stored))->toBe('Leave at the door')
        ->and($order->refresh()->notes)->toBe('Leave at the door')
        ->and($order->delivery_address)->toBe(['street' => 'King Fahd Rd']);

    $migration->down();
    expect(DB::table('orders')->where('id', $order->id)->value('notes'))->toBe('Leave at the door');
    $migration->up();
});

it('refuses a value that was not encrypted with the app key', function () {
    $order = $this->kit->deliveryOrder($this->kit->north);
    DB::table('orders')->where('id', $order->id)->update(['notes' => 'tampered']);

    expect(fn () => $order->refresh()->notes)->toThrow(DecryptException::class);
});

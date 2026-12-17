<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

it('names the brand on the customer view of an order, in history and detail', function () {
    $kit = OrderKit::build();
    $order = $kit->order($kit->north);

    $this->actingAsApp($kit->customer, 'customer')->getJson("/api/v1/orders/{$order->code}")
        ->assertOk()
        ->assertJsonPath('data.brand.id', $kit->brand->id)
        ->assertJsonPath('data.brand.slug', $kit->brand->slug)
        ->assertJsonPath('data.brand.name', $kit->brand->localized('name'));

    $this->actingAsApp($kit->customer, 'customer')->getJson('/api/v1/orders')
        ->assertOk()
        ->assertJsonPath('data.0.brand.slug', $kit->brand->slug);
});

<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
});

/**
 * Every branch endpoint of the restaurant app, as [method, path suffix, body].
 *
 * @return array<string, array{string, string, array<string, mixed>}>
 */
function restaurantBranchEndpoints(): array
{
    return [
        'board' => ['GET', '/orders', []],
        'history' => ['GET', '/orders/history', []],
        'controls' => ['POST', '/controls', ['action' => 'busy', 'minutes' => 10]],
        'stock' => ['GET', '/stock', []],
        'stock toggle' => ['POST', '/stock', ['type' => 'product', 'id' => 1, 'available' => false]],
        'kpis' => ['GET', '/kpis', []],
        'cash summary' => ['GET', '/cash-summary', []],
    ];
}

it('answers 404 for another branch', function (string $method, string $suffix, array $body) {
    $this->actingAsApp($this->kit->southStaff, 'restaurant')
        ->json($method, "/api/v1/branches/{$this->kit->north->id}{$suffix}", $body)
        ->assertNotFound();
})->with(restaurantBranchEndpoints());

it('refuses customer-app tokens with 403', function (string $method, string $suffix, array $body) {
    $this->actingAsApp($this->kit->customer, 'customer')
        ->json($method, "/api/v1/branches/{$this->kit->north->id}{$suffix}", $body)
        ->assertForbidden()
        ->assertJsonPath('message', 'This is only available in the restaurant app.');
})->with(restaurantBranchEndpoints());

it('refuses a staff member signed in with another app’s token', function () {
    $this->actingAsApp($this->kit->northStaff, 'customer')
        ->getJson('/api/v1/staff/branches')
        ->assertForbidden();
});

it('needs a signed-in user', function () {
    $this->getJson('/api/v1/staff/branches')->assertUnauthorized();
});

<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
});

it('lists the open orders of every branch the staff member works at, oldest first, with their branch', function () {
    $first = $this->kit->order($this->kit->north, ['status' => 'pending_acceptance']);
    $second = $this->kit->order($this->kit->south, ['status' => 'preparing']);
    $this->kit->order($this->kit->north, ['status' => 'delivered']);
    $this->kit->northStaff->branches()->attach($this->kit->south, ['role' => Role::BranchStaff->value]);

    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->getJson('/api/v1/staff/orders')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.code', $first->code)
        ->assertJsonPath('data.0.branch.id', $this->kit->north->id)
        ->assertJsonPath('data.0.branch.name', $this->kit->north->name_en)
        ->assertJsonPath('data.1.code', $second->code)
        ->assertJsonPath('data.1.branch_id', $this->kit->south->id)
        ->assertJsonPath('data.1.branch.name', $this->kit->south->name_en);
});

it('leaves out branches the staff member does not work at, and inactive ones', function () {
    $mine = $this->kit->order($this->kit->north, ['status' => 'accepted']);
    $this->kit->order($this->kit->south, ['status' => 'accepted']);
    $closed = Branch::factory()->for($this->kit->brand)->create(['is_active' => false]);
    $this->kit->northStaff->branches()->attach($closed, ['role' => Role::BranchStaff->value]);
    $this->kit->order($closed, ['status' => 'accepted']);

    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->getJson('/api/v1/staff/orders')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', $mine->code);
});

it('is only for the restaurant app', function () {
    $this->actingAsApp($this->kit->customer, 'customer')->getJson('/api/v1/staff/orders')->assertForbidden();
    $this->actingAsApp($this->kit->northStaff, 'customer')->getJson('/api/v1/staff/orders')->assertForbidden();
});

it('needs a signed-in user', function () {
    $this->getJson('/api/v1/staff/orders')->assertUnauthorized();
});

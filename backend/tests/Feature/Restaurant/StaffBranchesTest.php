<?php

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->kit->brand->forceFill(['colors' => ['primary' => '#C8102E']])->save();
});

it('lists the branches a staff member works at, with role and open orders', function () {
    $this->kit->order($this->kit->north, ['status' => 'pending_acceptance']);
    $this->kit->order($this->kit->north, ['status' => 'preparing']);
    $this->kit->order($this->kit->north, ['status' => 'delivered']);
    $this->kit->order($this->kit->south, ['status' => 'preparing']);

    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->getJson('/api/v1/staff/branches')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->kit->north->id)
        ->assertJsonPath('data.0.name', $this->kit->north->name_en)
        ->assertJsonPath('data.0.brand.id', $this->kit->brand->id)
        ->assertJsonPath('data.0.brand.primary_color', '#C8102E')
        ->assertJsonPath('data.0.brand.logo_url', null)
        ->assertJsonPath('data.0.status', 'open')
        ->assertJsonPath('data.0.busy_extra_minutes', 0)
        ->assertJsonPath('data.0.paused_until', null)
        ->assertJsonPath('data.0.auto_accept', false)
        ->assertJsonPath('data.0.timezone', 'Asia/Riyadh')
        ->assertJsonPath('data.0.role', 'branch_staff')
        ->assertJsonPath('data.0.open_orders', 2);
});

it('gives each branch the user’s highest role there', function () {
    $manager = $this->kit->manager($this->kit->north);
    $manager->branches()->attach($this->kit->south, ['role' => Role::BranchStaff->value]);

    $roles = collect($this->actingAsApp($manager, 'restaurant')->getJson('/api/v1/staff/branches')->assertOk()->json('data'))
        ->pluck('role', 'id');

    expect($roles->all())->toEqual([$this->kit->north->id => 'branch_manager', $this->kit->south->id => 'branch_staff']);

    $brandManager = User::factory()->staff(Role::BrandManager, $this->kit->company->id)->create()->refresh();
    $brandManager->managedBrands()->attach($this->kit->brand);

    $this->actingAsApp($brandManager, 'restaurant')->getJson('/api/v1/staff/branches')
        ->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.role', 'brand_manager')
        ->assertJsonPath('data.1.role', 'brand_manager');

    $hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    $this->actingAsApp($hq, 'restaurant')->getJson('/api/v1/staff/branches')
        ->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.role', 'company_admin');
});

it('leaves out inactive branches and shows a live pause', function () {
    $pausedUntil = now()->addMinutes(20)->startOfSecond();
    $this->kit->north->forceFill(['status' => BranchStatus::Paused, 'paused_until' => $pausedUntil])->save();
    $this->kit->northStaff->branches()->attach(
        Branch::factory()->for($this->kit->brand)->create(['is_active' => false]),
        ['role' => Role::BranchStaff->value],
    );

    $this->actingAsApp($this->kit->northStaff, 'restaurant')->getJson('/api/v1/staff/branches')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'paused')
        ->assertJsonPath('data.0.paused_until', $pausedUntil->utc()->format('Y-m-d\TH:i:s\Z'));
});

<?php

use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

it('removes location points and delivery photos past their retention, and keeps the rest', function () {
    config(['platform.privacy.location_days' => 30, 'platform.privacy.proof_photo_days' => 90]);
    Storage::fake('local');
    $kit = OrderKit::build();
    $driver = $kit->driver();
    $now = CarbonImmutable::now();

    foreach ([31, 45, 29, 1] as $daysAgo) {
        DB::table('driver_locations')->insert([
            'driver_id' => $driver->id, 'lat' => 25.3, 'lng' => 51.5, 'recorded_at' => $now->subDays($daysAgo),
            'created_at' => $now,
        ]);
    }

    $old = $kit->order($kit->north, ['delivered_at' => $now->subDays(91), 'proof_photo_path' => 'proofs/1/OLD.jpg']);
    $recent = $kit->order($kit->north, ['delivered_at' => $now->subDays(10), 'proof_photo_path' => 'proofs/1/NEW.jpg']);
    Storage::disk('local')->put('proofs/1/OLD.jpg', 'x');
    Storage::disk('local')->put('proofs/1/NEW.jpg', 'x');

    $this->artisan('privacy:prune')
        ->expectsOutputToContain('Removed 2 location points older than 30 days and 1 delivery photos older than 90 days')
        ->assertSuccessful();

    expect(DB::table('driver_locations')->count())->toBe(2)
        ->and(Order::withoutGlobalScopes()->find($old->id)?->proof_photo_path)->toBeNull()
        ->and(Order::withoutGlobalScopes()->find($recent->id)?->proof_photo_path)->toBe('proofs/1/NEW.jpg');
    Storage::disk('local')->assertMissing('proofs/1/OLD.jpg');
    Storage::disk('local')->assertExists('proofs/1/NEW.jpg');
});

it('runs every night', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('privacy:prune')->assertSuccessful();
});

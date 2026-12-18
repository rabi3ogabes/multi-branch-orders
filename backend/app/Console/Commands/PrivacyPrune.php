<?php

namespace App\Console\Commands;

use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes personal data the platform no longer needs, as /privacy promises:
 * driver location points older than platform.privacy.location_days and
 * proof-of-delivery photos older than platform.privacy.proof_photo_days.
 * Runs nightly; deletes in batches so a large backlog never holds a lock long.
 */
class PrivacyPrune extends Command
{
    protected $signature = 'privacy:prune';

    protected $description = 'Delete old driver location history and proof-of-delivery photos.';

    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $locationDays = max(1, (int) config('platform.privacy.location_days', 30));
        $photoDays = max(1, (int) config('platform.privacy.proof_photo_days', 90));

        $locations = 0;
        do {
            $ids = DB::table('driver_locations')
                ->where('recorded_at', '<', $now->subDays($locationDays))
                ->orderBy('id')->limit(5000)->pluck('id');
            $locations += $ids->isEmpty() ? 0 : DB::table('driver_locations')->whereIn('id', $ids)->delete();
        } while ($ids->count() === 5000);

        $photos = 0;
        Order::withoutGlobalScopes()
            ->whereNotNull('proof_photo_path')
            ->where('delivered_at', '<', $now->subDays($photoDays))
            ->select(['id', 'proof_photo_path'])
            ->chunkById(500, function ($orders) use (&$photos): void {
                foreach ($orders as $order) {
                    Storage::disk('local')->delete((string) $order->proof_photo_path);
                    Storage::disk('public')->delete((string) $order->proof_photo_path);
                    Order::withoutGlobalScopes()->whereKey($order->id)->update(['proof_photo_path' => null]);
                    $photos++;
                }
            });

        $this->components->info("Removed {$locations} location points older than {$locationDays} days and {$photos} delivery photos older than {$photoDays} days.");

        return self::SUCCESS;
    }
}

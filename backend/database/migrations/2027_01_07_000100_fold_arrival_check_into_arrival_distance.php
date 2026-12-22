<?php

use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The arrival check's on/off switch joins the arrival distance: an admin now
 * picks a distance, or "any distance" (0). A level that had switched the
 * check off keeps it off as distance 0.
 */
return new class extends Migration
{
    private const SWITCH = 'delivery.arrival_check';

    private const DISTANCE = 'delivery.arrival_radius_m';

    public function up(): void
    {
        $rows = DB::table('settings')->where('key', self::SWITCH)->get(['scope_type', 'scope_id', 'value']);
        foreach ($rows as $row) {
            if (json_decode((string) $row->value) === false) {
                DB::table('settings')->updateOrInsert(
                    ['scope_type' => $row->scope_type, 'scope_id' => $row->scope_id, 'key' => self::DISTANCE],
                    ['value' => json_encode(0), 'updated_at' => now(), 'created_at' => now()],
                );
            }
            $this->flush((string) $row->scope_type, $row->scope_id === null ? null : (int) $row->scope_id);
        }
        DB::table('settings')->where('key', self::SWITCH)->delete();
    }

    public function down(): void
    {
        $rows = DB::table('settings')->where('key', self::DISTANCE)->get(['id', 'scope_type', 'scope_id', 'value']);
        foreach ($rows as $row) {
            if (json_decode((string) $row->value) !== 0) {
                continue;
            }
            DB::table('settings')->insert([
                'scope_type' => $row->scope_type, 'scope_id' => $row->scope_id, 'key' => self::SWITCH,
                'value' => json_encode(false), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('settings')->where('id', $row->id)->delete();
            $this->flush((string) $row->scope_type, $row->scope_id === null ? null : (int) $row->scope_id);
        }
    }

    private function flush(string $level, ?int $id): void
    {
        $scope = SettingLevel::tryFrom($level);
        if ($scope !== null) {
            app(SettingsService::class)->flush($scope, $id);
        }
    }
};

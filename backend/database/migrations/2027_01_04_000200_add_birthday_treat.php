<?php

use App\Domain\Marketing\Campaigns\CampaignDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The birthday campaign now starts with a treat: a personal coupon on the
 * customer's day (CampaignDefaults::birthdayTreat). Birthday campaigns HQ
 * never edited get it too; one HQ changed keeps HQ's choice.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('campaigns')
            ->where('trigger', 'birthday')
            ->whereNull('reward')
            ->whereColumn('created_at', 'updated_at')
            ->update(['reward' => json_encode(CampaignDefaults::birthdayTreat()->toArray())]);
    }

    public function down(): void
    {
        // The treat stays: HQ switches it off on the campaign (Reward: none).
    }
};

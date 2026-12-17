<?php

namespace Database\Seeders;

use App\Domain\Marketing\Campaigns\CampaignDefaults;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Roles everywhere; demo company, brands, menus and users only outside
     * production (see database/seeders/README.md). Every company then gets
     * the default automatic campaigns (existing ones are left alone).
     */
    public function run(): void
    {
        $this->call(RolesSeeder::class);

        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }

        app(CampaignDefaults::class)->installAll();
    }
}

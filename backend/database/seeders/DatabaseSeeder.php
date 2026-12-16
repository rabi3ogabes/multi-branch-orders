<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Roles everywhere; demo company, brands, menus and users only outside
     * production (see database/seeders/README.md).
     */
    public function run(): void
    {
        $this->call(RolesSeeder::class);

        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}

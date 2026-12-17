<?php

namespace App\Console\Commands;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Company;
use App\Domain\Dispatch\Simulation\Simulator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Simulated drivers on the live clock: they come online near the company's
 * branches and work whatever the dispatcher (dispatch:tick, run by the
 * scheduler) offers them.
 */
class DispatchSimulate extends Command
{
    protected $signature = 'dispatch:simulate
        {--drivers=5 : How many simulated drivers}
        {--company= : Company id or slug (default: the demo company, else the first)}
        {--seconds=300 : How long to run, in real seconds}
        {--speed=8 : Simulated seconds per real second}';

    protected $description = 'Run simulated drivers that accept offers and deliver through the real dispatch services';

    public function handle(Simulator $simulator): int
    {
        $company = $this->company();
        if ($company === null) {
            $this->error('No company found. Seed the demo data first: php artisan db:seed');

            return self::FAILURE;
        }

        $count = max(1, min(200, (int) $this->option('drivers')));
        $seconds = max(1, (int) $this->option('seconds'));
        $speed = max(1, min(120, (int) $this->option('speed')));
        $simulator->onEvent(fn (string $line) => $this->line(sprintf('[%s] %s', CarbonImmutable::now()->format('H:i:s'), $line)));

        $drivers = $simulator->ensureDrivers($company, $count);
        $branches = Branch::withoutGlobalScopes()->where('company_id', $company->id)->where('is_active', true)->orderBy('id')->get();
        $simulator->bringOnline($drivers, $branches, CarbonImmutable::now());
        $this->info(sprintf('%d drivers online for %s. Running %d s at %d× (dispatch:tick runs from the scheduler).', $count, $company->name, $seconds, $speed));

        for ($i = 0; $i < $seconds; $i++) {
            $simulator->tick($drivers, $speed, CarbonImmutable::now());
            sleep(1);
        }

        $simulator->stop($drivers, CarbonImmutable::now());

        return self::SUCCESS;
    }

    private function company(): ?Company
    {
        $option = $this->option('company');
        if (is_string($option) && $option !== '') {
            return Company::query()->where(is_numeric($option) ? 'id' : 'slug', $option)->first();
        }

        return Company::query()->where('slug', 'saffron-table')->first() ?? Company::query()->orderBy('id')->first();
    }
}

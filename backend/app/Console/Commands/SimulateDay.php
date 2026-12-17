<?php

namespace App\Console\Commands;

use App\Domain\Branches\Models\Company;
use App\Domain\Shared\Settings\SettingsService;
use App\Domain\Simulation\DayReport;
use App\Domain\Simulation\DaySimulation;
use App\Domain\Simulation\RollbackSandbox;
use Illuminate\Cache\CacheManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * The Phase 9 end-to-end check: a full trading day on a simulated clock
 * through the real domain services (see DaySimulation), then a checklist
 * of the automations that must have fired and the headline KPIs.
 *
 * By default (--dry-run) the whole day runs in a database transaction that
 * is rolled back, with an in-memory cache, so nothing it does survives;
 * --keep commits it (demo data for dashboards). Outbound channels are
 * always local: push and WhatsApp to the log, mail to memory, broadcasts
 * off, queued work inline, driver positions in the database.
 */
class SimulateDay extends Command
{
    protected $signature = 'simulate:day
        {--company= : Company id or slug (default: the demo company)}
        {--orders=120 : Orders over the day (at least 10)}
        {--seed= : Random seed, to replay the same day}
        {--dry-run : Roll everything back at the end (the default)}
        {--keep : Keep the simulated day in the database}';

    protected $description = 'Simulate a full trading day through the real services and check every automation fired';

    public function handle(RollbackSandbox $sandbox): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('simulate:day creates orders, customers and drivers; it never runs in production.');

            return self::FAILURE;
        }
        if ($this->option('keep') && $this->option('dry-run')) {
            $this->error('Choose --dry-run or --keep, not both.');

            return self::FAILURE;
        }

        $company = $this->company();
        if ($company === null) {
            $this->error('No such company. Seed the demo data first: php artisan db:seed');

            return self::FAILURE;
        }

        $keep = (bool) $this->option('keep');
        $seed = is_numeric($this->option('seed')) ? (int) $this->option('seed') : random_int(1, PHP_INT_MAX >> 1);
        mt_srand($seed);
        $this->isolate($keep);

        $orders = max(10, (int) $this->option('orders'));
        $this->line(sprintf('<fg=gray>seed %d · %s</>', $seed, $keep ? 'kept in the database (--keep)' : 'dry run: rolled back at the end'));

        $day = fn (): DayReport => $this->laravel->make(DaySimulation::class)
            ->onEvent(fn (string $line) => $this->event($line))
            ->run($company, $orders);

        $report = $keep ? $day() : $sandbox->run($day);

        return $this->summary($report);
    }

    private function company(): ?Company
    {
        $option = $this->option('company');
        if (is_string($option) && $option !== '') {
            return Company::query()->where(is_numeric($option) ? 'id' : 'slug', $option)->first();
        }

        return Company::query()->where('slug', 'saffron-table')->first();
    }

    /**
     * Keep the simulation's side effects local. On a dry run the cache is
     * in memory too, so nothing cached from rolled-back rows outlives it.
     */
    private function isolate(bool $keep): void
    {
        config([
            'platform.push.driver' => 'log',
            'whatsapp.driver' => 'log',
            'mail.default' => 'array',
            'broadcasting.default' => 'null',
            'queue.default' => 'sync',
            'platform.dispatch.locator' => 'database',
        ]);

        if (! $keep) {
            /** @var CacheManager $cache */
            $cache = $this->laravel->make('cache');
            $cache->setDefaultDriver('array');
            $this->laravel->forgetInstance('cache.store');
            Cache::clearResolvedInstances();
            // Singletons holding the old store pick up the in-memory one.
            $this->laravel->forgetInstance(SettingsService::class);
        }
    }

    private function event(string $line): void
    {
        [$meta, $text] = explode('|', $line, 2) + [1 => ''];
        $verbose = $meta[0] === 'v';
        $this->line(sprintf('  <fg=gray>%s</>  %s', substr($meta, 1), $text), verbosity: $verbose ? 'v' : null);
    }

    private function summary(DayReport $report): int
    {
        $this->newLine();
        $this->info('Automations');
        foreach ($report->checks as $check) {
            $this->line(sprintf('  %s  %-32s %s', $check->passed ? '<fg=green>PASS</>' : '<fg=red>FAIL</>', $check->label, $check->detail));
        }

        $k = $report->kpis;
        $pct = fn (?float $v) => $v === null ? 'n/a' : number_format($v, 1).'%';
        $sec = fn (?int $v) => $v === null ? 'n/a' : $v.' s';

        $this->newLine();
        $this->info('KPIs');
        $this->table(['KPI', 'Value', 'Target'], [
            ['Accepted without a human tap', $pct($k['auto_accept_pct']).sprintf(' (%d of %d)', $k['auto_accepted'], $k['accepted']), '≥ 90%'],
            ['Placed → accepted, p50', $sec($k['accept_p50_s']), '< 60 s'],
            ['Placed → accepted, p95', $sec($k['accept_p95_s']), '—'],
            ['On time (vs promised)', $pct($k['on_time_pct']), '≥ 90%'],
            ['Orders placed / planned', $k['orders_placed'].' / '.$k['orders_planned'].($k['refused_at_checkout'] > 0 ? sprintf(' (%d refused at checkout)', $k['refused_at_checkout']) : ''), '—'],
            ['Delivered / cancelled', $k['delivered'].' / '.$k['cancelled'], '—'],
            ['Drivers / simulated time', $k['drivers'].' / '.intdiv($k['simulated_minutes'], 60).'h '.($k['simulated_minutes'] % 60).'m', '—'],
        ]);

        if ($report->passed()) {
            $this->info('Every automation fired.');

            return self::SUCCESS;
        }

        $this->error('Some automations did not fire: see FAIL above.');

        return self::FAILURE;
    }
}

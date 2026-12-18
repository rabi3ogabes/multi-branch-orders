<?php

namespace App\Console\Commands;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Customer;
use App\Domain\Dispatch\ShiftService;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Seeds the accounts a k6 load test signs in with (see tests/load and
 * docs/load-testing.md): customers with app:customer tokens and online
 * drivers with app:driver tokens, plus a delivery target per customer
 * (a point inside a branch zone and an orderable cart). Everything goes to
 * one JSON file outside public/, by default storage/app/loadtest/tokens.json.
 *
 * Re-running is safe: the same phone numbers are reused and their earlier
 * load-test tokens revoked.
 */
class LoadtestPrepare extends Command
{
    public const TOKEN_NAME = 'loadtest';

    private const CUSTOMER_PREFIX = '+96650996';

    private const DRIVER_PREFIX = '+96650995';

    protected $signature = 'loadtest:prepare
        {--customers=500 : Customer accounts (and tokens)}
        {--drivers=300 : Driver accounts, put online near the branches}
        {--company= : Company id or slug (default: the demo company, else the first)}
        {--output= : Where to write the tokens (default storage/app/loadtest/tokens.json)}
        {--force : Allow running with APP_ENV=production}';

    protected $description = 'Seed load-test customers and drivers and write their API tokens for k6';

    public function handle(ShiftService $shifts, TenantContext $tenancy): int
    {
        if ($this->laravel->isProduction() && ! $this->option('force')) {
            $this->error('This creates accounts and tokens. Refusing in production; pass --force on a staging copy only.');

            return self::FAILURE;
        }

        $customers = max(1, min(9999, (int) $this->option('customers')));
        $drivers = max(0, min(9999, (int) $this->option('drivers')));
        $company = $this->company();
        if ($company === null) {
            $this->error('No company found. Seed one first (php artisan db:seed).');

            return self::FAILURE;
        }

        $branches = Branch::withoutGlobalScopes()->where('company_id', $company->id)->where('is_active', true)
            ->whereNotNull('delivery_zone')->orderBy('id')->get();
        $carts = $this->carts($branches, $tenancy);
        if ($branches->isEmpty() || $carts === []) {
            $this->error('The company needs an active branch with a delivery zone and an orderable product.');

            return self::FAILURE;
        }

        $now = CarbonImmutable::now();
        $this->info(sprintf('Preparing %d customers and %d drivers for %s…', $customers, $drivers, $company->name));

        $customerRows = [];
        $bar = $this->output->createProgressBar($customers + $drivers);
        for ($n = 1; $n <= $customers; $n++) {
            $user = $this->user(self::CUSTOMER_PREFIX, $n, 'Load Customer', UserType::Customer, Role::Customer, null, $now);
            Customer::for($user);
            $branch = $branches[($n - 1) % $branches->count()];
            [$lat, $lng] = $this->pointIn($branch, $n);
            $customerRows[] = [
                'token' => $this->token($user, ClientApp::Customer),
                'target' => ['brand_id' => $branch->brand_id, 'lat' => $lat, 'lng' => $lng, 'items' => $carts[$branch->brand_id] ?? reset($carts)],
            ];
            $bar->advance();
        }

        $driverRows = [];
        for ($n = 1; $n <= $drivers; $n++) {
            $user = $this->user(self::DRIVER_PREFIX, $n, 'Load Driver', UserType::Driver, Role::Driver, null, $now);
            $driver = Driver::withoutGlobalScopes()->firstOrCreate(['user_id' => $user->id], ['company_id' => $company->id]);
            $driver->forceFill(['company_id' => $company->id, 'active' => true])->save();
            if ($driver->refresh()->status === DriverStatus::Offline) {
                $shifts->goOnline($driver, $now);
            }
            $branch = $branches[($n - 1) % $branches->count()];
            [$lat, $lng] = $this->pointIn($branch, $n + 7919);
            $driverRows[] = ['token' => $this->token($user, ClientApp::Driver), 'lat' => $lat, 'lng' => $lng];
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();

        $path = $this->outputPath();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, (string) json_encode([
            'generated_at' => $now->toIso8601ZuluString(),
            'company' => ['id' => $company->id, 'slug' => $company->slug],
            'customers' => $customerRows,
            'drivers' => $driverRows,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        @chmod($path, 0600);

        $this->info(sprintf('Wrote %d customer and %d driver tokens to %s', count($customerRows), count($driverRows), $path));
        $this->line('<fg=gray>Run: k6 run -e BASE_URL=https://staging.example -e TOKENS_FILE='.$path.' tests/load/orders.js</>');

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

    private function outputPath(): string
    {
        $option = $this->option('output');

        return is_string($option) && $option !== '' ? $option : storage_path('app/loadtest/tokens.json');
    }

    private function user(string $prefix, int $n, string $name, UserType $type, Role $role, ?int $companyId, CarbonImmutable $now): User
    {
        $user = User::query()->firstOrCreate(
            ['phone' => $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT)],
            ['name' => $name.' '.$n, 'type' => $type, 'locale' => 'en', 'is_active' => true, 'company_id' => $companyId, 'phone_verified_at' => $now],
        );
        if (! $user->hasRole($role->value)) {
            $user->assignRole($role->value);
        }

        return $user;
    }

    /** A fresh token for the app; earlier load-test tokens of the user are revoked. */
    private function token(User $user, ClientApp $app): string
    {
        PersonalAccessToken::query()
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->id)
            ->where('name', self::TOKEN_NAME)
            ->delete();

        return $user->createToken(self::TOKEN_NAME, [$app->ability()])->plainTextToken;
    }

    /**
     * A deterministic point inside the branch's zone, 0.3–2.5 km out.
     *
     * @return array{0: float, 1: float}
     */
    private function pointIn(Branch $branch, int $n): array
    {
        for ($try = 0; $try < 12; $try++) {
            $angle = deg2rad(($n * 137 + $try * 53) % 360);
            $km = max(0.3, 0.3 + (($n * 7 + $try) % 23) / 10 - $try * 0.2);
            $lat = $branch->lat + ($km / 110.574) * cos($angle);
            $lng = $branch->lng + ($km / (111.320 * cos(deg2rad($branch->lat)))) * sin($angle);
            if ($branch->coversPoint($lat, $lng)) {
                return [round($lat, 6), round($lng, 6)];
            }
        }

        return [$branch->lat, $branch->lng];
    }

    /**
     * One orderable line per brand: the first active product with its
     * required options.
     *
     * @param  Collection<int, Branch>  $branches
     * @return array<int, list<array{product_id: int, quantity: int, option_ids: list<int>}>>
     */
    private function carts(Collection $branches, TenantContext $tenancy): array
    {
        $carts = [];
        foreach ($branches->pluck('brand_id')->unique() as $brandId) {
            $product = $tenancy->bypass(fn () => Product::query()
                ->whereHas('category', fn ($q) => $q->where('brand_id', $brandId)->where('is_active', true))
                ->where('is_active', true)
                ->orderBy('id')
                ->first());
            if ($product === null) {
                continue;
            }

            $options = OptionGroup::query()->where('product_id', $product->id)->where('min_select', '>', 0)->with('options')->get()
                ->flatMap(fn (OptionGroup $group) => $group->options->where('is_active', true)->sortBy('sort')->take($group->min_select)->pluck('id'))
                ->map(fn (mixed $id): int => (int) $id)
                ->all();
            $options = array_values($options);
            $carts[(int) $brandId] = [['product_id' => $product->id, 'quantity' => 1, 'option_ids' => $options]];
        }

        return $carts;
    }
}

<?php

namespace Tests\Support;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Identity\Enums\Role;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Models\User;
use Database\Seeders\RolesSeeder;

/**
 * Two companies, each with two brands of two branches, and one user per role.
 * The second company exists only to prove nothing leaks across companies.
 */
final class World
{
    public Company $company;

    public Company $otherCompany;

    /** @var array<string, Brand> */
    public array $brands = [];

    /** @var array<string, Branch> */
    public array $branches = [];

    /** @var array<string, Product> */
    public array $products = [];

    public User $hq;

    public User $brandManager;

    public User $branchManager;

    public User $staff;

    public User $customer;

    public User $driver;

    public static function build(): self
    {
        (new RolesSeeder)->run();
        $world = new self;

        $world->company = Company::factory()->create();
        $world->otherCompany = Company::factory()->create();

        foreach (['a' => $world->company, 'b' => $world->company, 'x' => $world->otherCompany] as $key => $company) {
            $brand = Brand::factory()->for($company)->create(['slug' => "brand-{$key}"]);
            $world->brands[$key] = $brand;
            foreach ([1, 2] as $n) {
                $world->branches["{$key}{$n}"] = Branch::factory()->for($brand)->create(['slug' => "branch-{$key}{$n}"]);
            }
            $category = Category::factory()->for($brand)->create();
            $world->products[$key] = Product::factory()->create(['category_id' => $category->id]);
        }

        $world->hq = User::factory()->staff(Role::HqAdmin, $world->company->id)->create();

        $world->brandManager = User::factory()->staff(Role::BrandManager, $world->company->id)->create();
        $world->brandManager->managedBrands()->attach($world->brands['a']);

        $world->branchManager = User::factory()->staff(Role::BranchManager, $world->company->id)->create();
        $world->branchManager->branches()->attach($world->branches['a1'], ['role' => Role::BranchManager->value]);

        $world->staff = User::factory()->staff(Role::BranchStaff, $world->company->id)->create();
        $world->staff->branches()->attach($world->branches['a2'], ['role' => Role::BranchStaff->value]);

        $world->customer = User::factory()->customer()->create();
        $world->driver = User::factory()->driver()->create();

        return $world;
    }
}

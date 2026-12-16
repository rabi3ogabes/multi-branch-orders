<?php

namespace App\Domain\Identity\Enums;

/**
 * Spatie role names. What a role may do comes from policies; which records
 * it sees comes from tenant scoping (brand_user / branch_user / company).
 */
enum Role: string
{
    case HqAdmin = 'hq_admin';
    case BrandManager = 'brand_manager';
    case BranchManager = 'branch_manager';
    case BranchStaff = 'branch_staff';
    case Driver = 'driver';
    case Customer = 'customer';

    /**
     * Roles that may sign in to the admin panel.
     *
     * @return list<string>
     */
    public static function panelRoles(): array
    {
        return [self::HqAdmin->value, self::BrandManager->value, self::BranchManager->value];
    }

    /**
     * Roles that may sign in to the restaurant app.
     *
     * @return list<string>
     */
    public static function restaurantRoles(): array
    {
        return [self::BrandManager->value, self::BranchManager->value, self::BranchStaff->value];
    }

    public function label(): string
    {
        return match ($this) {
            self::HqAdmin => 'HQ admin',
            self::BrandManager => 'Brand manager',
            self::BranchManager => 'Branch manager',
            self::BranchStaff => 'Branch staff',
            self::Driver => 'Driver',
            self::Customer => 'Customer',
        };
    }
}

<?php

namespace App\Domain\Access;

use App\Filament\Navigation\AdminNavigationGroup;
use App\Filament\Pages\AutomationSettings;
use App\Filament\Pages\CampaignDashboard;
use App\Filament\Pages\ControlTower;
use App\Filament\Pages\Dispatcher;
use App\Filament\Pages\DriveThruWindow;
use App\Filament\Pages\FailedJobs;
use App\Filament\Pages\NotificationCosts;
use App\Filament\Pages\PrepTimeModels;
use App\Filament\Pages\Reports;
use App\Filament\Resources\AppThemes\AppThemeResource;
use App\Filament\Resources\Branches\BranchResource;
use App\Filament\Resources\Brands\BrandResource;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Drivers\DriverResource;
use App\Filament\Resources\LoyaltyBadges\LoyaltyBadgeResource;
use App\Filament\Resources\LoyaltyPartners\LoyaltyPartnerResource;
use App\Filament\Resources\LoyaltyRewards\LoyaltyRewardResource;
use App\Filament\Resources\LoyaltyStampCards\LoyaltyStampCardResource;
use App\Filament\Resources\NotificationLogs\NotificationLogResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\WhatsAppTemplates\WhatsAppTemplateResource;

/**
 * Every admin area, in sidebar order: what "My access" lists and what staff
 * can ask HQ for.
 */
final class Capabilities
{
    /** @return list<Capability> */
    public static function all(): array
    {
        return [
            new Capability('control_tower', ControlTower::class),
            new Capability('drive_thru_window', DriveThruWindow::class),
            new Capability('dispatcher', Dispatcher::class),
            new Capability('brands', BrandResource::class),
            new Capability('branches', BranchResource::class),
            new Capability('categories', CategoryResource::class),
            new Capability('products', ProductResource::class),
            new Capability('coupons', CouponResource::class),
            new Capability('campaigns', CampaignResource::class),
            new Capability('campaign_dashboard', CampaignDashboard::class),
            new Capability('broadcasts', BroadcastResource::class),
            new Capability('loyalty_rewards', LoyaltyRewardResource::class),
            new Capability('loyalty_stamp_cards', LoyaltyStampCardResource::class),
            new Capability('loyalty_badges', LoyaltyBadgeResource::class),
            new Capability('loyalty_partners', LoyaltyPartnerResource::class),
            new Capability('reports', Reports::class),
            new Capability('notification_costs', NotificationCosts::class),
            new Capability('notification_logs', NotificationLogResource::class),
            new Capability('prep_time_models', PrepTimeModels::class, requestable: false),
            new Capability('users', UserResource::class),
            new Capability('drivers', DriverResource::class),
            new Capability('automation_settings', AutomationSettings::class),
            new Capability('app_themes', AppThemeResource::class, requestable: false),
            new Capability('whatsapp_templates', WhatsAppTemplateResource::class, requestable: false),
            new Capability('failed_jobs', FailedJobs::class, requestable: false),
        ];
    }

    public static function find(string $key): ?Capability
    {
        foreach (self::all() as $capability) {
            if ($capability->key === $key) {
                return $capability;
            }
        }

        return null;
    }

    /**
     * The areas grouped by sidebar section, in sidebar order.
     *
     * @return array<string, list<Capability>> keyed by AdminNavigationGroup case name
     */
    public static function grouped(): array
    {
        $groups = [];
        foreach (AdminNavigationGroup::cases() as $case) {
            $groups[$case->name] = [];
        }
        foreach (self::all() as $capability) {
            $groups[$capability->group() ?? AdminNavigationGroup::Settings->name][] = $capability;
        }

        return array_filter($groups);
    }
}

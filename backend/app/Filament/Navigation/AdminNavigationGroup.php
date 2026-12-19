<?php

namespace App\Filament\Navigation;

use Filament\Navigation\NavigationGroup;
use Filament\Support\Contracts\HasLabel;

/**
 * The admin sidebar's sections, in display order. Each one starts closed and
 * opens when pressed; the section of the current page stays open.
 */
enum AdminNavigationGroup: string implements HasLabel
{
    case Operations = 'operations';
    case Brands = 'brands';
    case Menu = 'menu';
    case Marketing = 'marketing';
    case Loyalty = 'loyalty';
    case Insights = 'insights';
    case People = 'people';
    case Settings = 'settings';

    public function getLabel(): string
    {
        return __("admin_nav.groups.{$this->value}");
    }

    /**
     * Filament reads enum labels once at boot, before the visitor's language
     * is known; these groups translate on every request.
     *
     * @return array<string, NavigationGroup>
     */
    public static function navigationGroups(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case): array => [
                $case->name => NavigationGroup::make()->label(fn (): string => $case->getLabel()),
            ])
            ->all();
    }
}

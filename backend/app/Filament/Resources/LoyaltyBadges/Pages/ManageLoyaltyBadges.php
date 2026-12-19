<?php

namespace App\Filament\Resources\LoyaltyBadges\Pages;

use App\Filament\Resources\LoyaltyBadges\LoyaltyBadgeResource;
use App\Filament\Resources\LoyaltyRewards\LoyaltyRewardResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLoyaltyBadges extends ManageRecords
{
    protected static string $resource = LoyaltyBadgeResource::class;

    public function getSubheading(): string
    {
        return __('loyalty.badges.admin.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('loyalty.badges.admin.create'))
                ->mutateDataUsing(fn (array $data): array => [
                    ...LoyaltyBadgeResource::toRecord($data),
                    'company_id' => LoyaltyRewardResource::user()?->company_id,
                ]),
        ];
    }
}

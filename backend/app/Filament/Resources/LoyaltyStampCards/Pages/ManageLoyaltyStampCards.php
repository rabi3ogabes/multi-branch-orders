<?php

namespace App\Filament\Resources\LoyaltyStampCards\Pages;

use App\Filament\Resources\LoyaltyRewards\LoyaltyRewardResource;
use App\Filament\Resources\LoyaltyStampCards\LoyaltyStampCardResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLoyaltyStampCards extends ManageRecords
{
    protected static string $resource = LoyaltyStampCardResource::class;

    public function getSubheading(): string
    {
        return __('loyalty.stamps.admin.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('loyalty.stamps.admin.create'))
                ->mutateDataUsing(fn (array $data): array => [
                    ...LoyaltyStampCardResource::toRecord($data),
                    'company_id' => LoyaltyRewardResource::user()?->company_id,
                ]),
        ];
    }
}

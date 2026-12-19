<?php

namespace App\Filament\Resources\LoyaltyRewards\Pages;

use App\Filament\Resources\LoyaltyRewards\LoyaltyRewardResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLoyaltyRewards extends ManageRecords
{
    protected static string $resource = LoyaltyRewardResource::class;

    public function getSubheading(): string
    {
        return __('loyalty.rewards.admin.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('loyalty.rewards.admin.create'))
                ->mutateDataUsing(fn (array $data): array => [
                    ...LoyaltyRewardResource::toRecord($data),
                    'company_id' => LoyaltyRewardResource::user()?->company_id,
                ]),
        ];
    }
}

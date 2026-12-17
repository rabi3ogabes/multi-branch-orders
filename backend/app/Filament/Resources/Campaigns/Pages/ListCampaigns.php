<?php

namespace App\Filament\Resources\Campaigns\Pages;

use App\Filament\Resources\Campaigns\CampaignResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListCampaigns extends ListRecords
{
    protected static string $resource = CampaignResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return __('marketing.admin.campaigns.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('marketing.admin.campaigns.create')),
        ];
    }
}

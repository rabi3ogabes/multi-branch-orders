<?php

namespace App\Filament\Resources\Broadcasts\Pages;

use App\Filament\Resources\Broadcasts\BroadcastResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListBroadcasts extends ListRecords
{
    protected static string $resource = BroadcastResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return __('marketing.admin.broadcasts.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('marketing.admin.broadcasts.create')),
        ];
    }
}

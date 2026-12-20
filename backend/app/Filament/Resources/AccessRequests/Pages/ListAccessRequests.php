<?php

namespace App\Filament\Resources\AccessRequests\Pages;

use App\Filament\Pages\MyAccess;
use App\Filament\Resources\AccessRequests\AccessRequestResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListAccessRequests extends ListRecords
{
    protected static string $resource = AccessRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('new')
                ->label(__('admin_access.requests.new'))
                ->icon(Heroicon::OutlinedPlus)
                ->url(MyAccess::getUrl())
                ->visible(! AccessRequestResource::isHq()),
        ];
    }
}

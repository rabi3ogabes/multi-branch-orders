<?php

namespace App\Filament\Resources\Integrations\Pages;

use App\Filament\Resources\Integrations\IntegrationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListIntegrations extends ListRecords
{
    protected static string $resource = IntegrationResource::class;

    public function getSubheading(): string
    {
        return __('integrations.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}

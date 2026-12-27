<?php

namespace App\Filament\Resources\Integrations\Pages;

use App\Domain\Integrations\Models\Integration;
use App\Filament\Resources\Integrations\IntegrationResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * @property Integration $record
 */
class EditIntegration extends EditRecord
{
    protected static string $resource = IntegrationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            IntegrationResource::checkAction(),
            IntegrationResource::signInCodesAction(),
            DeleteAction::make()->modalDescription(__('integrations.delete_help')),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return IntegrationResource::hideSecrets($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return IntegrationResource::keepSecrets($data, $this->record, $this->record->settings);
    }

    protected function getRedirectUrl(): string
    {
        return IntegrationResource::getUrl('index');
    }
}

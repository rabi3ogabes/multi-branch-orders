<?php

namespace App\Filament\Resources\MessageTemplates\Pages;

use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditMessageTemplate extends EditRecord
{
    protected static string $resource = MessageTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label(__('message_templates.restore'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->modalHeading(__('message_templates.restore_heading'))
                ->modalDescription(__('message_templates.restore_help')),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return MessageTemplateResource::withDefaults($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // The message can't change on edit, so the form doesn't send it.
        $data['event'] = $this->getRecord()->getAttribute('event');

        return MessageTemplateResource::onlyChanges($data);
    }

    protected function getRedirectUrl(): string
    {
        return MessageTemplateResource::getUrl('index');
    }
}

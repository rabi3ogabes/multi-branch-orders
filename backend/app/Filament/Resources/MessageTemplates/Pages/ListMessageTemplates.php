<?php

namespace App\Filament\Resources\MessageTemplates\Pages;

use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMessageTemplates extends ListRecords
{
    protected static string $resource = MessageTemplateResource::class;

    public function getSubheading(): string
    {
        return __('message_templates.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('message_templates.create'))];
    }
}

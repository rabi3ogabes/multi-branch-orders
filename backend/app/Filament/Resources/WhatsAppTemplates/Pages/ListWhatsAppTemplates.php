<?php

namespace App\Filament\Resources\WhatsAppTemplates\Pages;

use App\Domain\Notifications\WhatsApp\TemplateSync;
use App\Filament\Resources\WhatsAppTemplates\WhatsAppTemplateResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

class ListWhatsAppTemplates extends ListRecords
{
    protected static string $resource = WhatsAppTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')
                ->label(__('whatsapp_admin.templates.sync.action'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function (TemplateSync $sync): void {
                    try {
                        $tally = $sync->run();
                    } catch (RuntimeException $e) {
                        Notification::make()->danger()
                            ->title(__('whatsapp_admin.templates.sync.failed'))
                            ->body($e->getMessage())
                            ->send();

                        return;
                    }

                    Notification::make()->success()
                        ->title(__('whatsapp_admin.templates.sync.done'))
                        ->body(__('whatsapp_admin.templates.sync.done_body', $tally))
                        ->send();
                }),
        ];
    }
}

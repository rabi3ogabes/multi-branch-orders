<?php

namespace App\Filament\Resources\AppThemes\Pages;

use App\Filament\Resources\AppThemes\AppThemeResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListAppThemes extends ListRecords
{
    protected static string $resource = AppThemeResource::class;

    public function getSubheading(): string
    {
        return 'Dress the store for Qatar\'s occasions: colours, a banner and the app icon, on the dates you set.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('planYear')
                ->label('Plan the Qatar year')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Adds National Day, Sport Day, Ramadan, Garangao, both Eids and New Year for the next twelve months, each with its ready look. Occasions already planned are kept. Islamic dates are estimates: adjust them when Qatar announces.')
                ->action(function (): void {
                    $added = AppThemeResource::planYear();
                    Notification::make()
                        ->title($added === 0 ? 'The year is already planned' : "Added {$added} occasions")
                        ->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}

<?php

namespace App\Filament\Resources\AppThemes\Pages;

use App\Filament\Resources\AppThemes\AppThemeResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAppTheme extends EditRecord
{
    protected static string $resource = AppThemeResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}

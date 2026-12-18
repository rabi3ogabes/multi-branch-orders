<?php

namespace App\Filament\Resources\AppThemes\Pages;

use App\Domain\Branding\ThemePreset;
use App\Filament\Resources\AppThemes\AppThemeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAppTheme extends CreateRecord
{
    protected static string $resource = AppThemeResource::class;

    protected function afterFill(): void
    {
        // Start from the default occasion (National Day): its look and next dates.
        AppThemeResource::applyPreset(ThemePreset::NationalDay->value, function (string $key, mixed $value): void {
            $this->data[$key] = $value;
        });
    }
}

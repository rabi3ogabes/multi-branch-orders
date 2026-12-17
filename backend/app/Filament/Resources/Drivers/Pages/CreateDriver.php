<?php

namespace App\Filament\Resources\Drivers\Pages;

use App\Domain\Drivers\Enums\DriverStatus;
use App\Filament\Resources\Drivers\DriverResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDriver extends CreateRecord
{
    protected static string $resource = DriverResource::class;

    /**
     * The profile joins the HQ's company and starts offline; the driver app
     * takes it online.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [
            ...$data,
            'company_id' => auth()->user()?->company_id,
            'status' => DriverStatus::Offline->value,
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}

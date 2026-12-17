<?php

namespace App\Filament\Resources\Drivers\Pages;

use App\Domain\Drivers\Models\Driver;
use App\Filament\Resources\Drivers\DriverResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditDriver extends EditRecord
{
    protected static string $resource = DriverResource::class;

    public function getTitle(): string|Htmlable
    {
        /** @var Driver $driver */
        $driver = $this->getRecord();

        return $driver->user->name;
    }

    /**
     * Only the HQ-editable fields are saved; status, location and cash stay
     * with the dispatch services.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return array_intersect_key($data, array_flip(['vehicle', 'cash_limit', 'active']));
    }
}

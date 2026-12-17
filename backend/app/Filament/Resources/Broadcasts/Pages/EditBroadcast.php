<?php

namespace App\Filament\Resources\Broadcasts\Pages;

use App\Domain\Marketing\Models\Broadcast;
use App\Domain\Marketing\Segments\SegmentQuery;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * @property Broadcast $record
 */
class EditBroadcast extends EditRecord
{
    protected static string $resource = BroadcastResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            ...$data,
            'segment' => SegmentQuery::normalize($this->record->segment),
            'variants' => BroadcastResource::variantsToForm($this->record->variants),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return BroadcastResource::dehydrate($data);
    }

    protected function getHeaderActions(): array
    {
        return [
            BroadcastResource::sendNowAction(),
            BroadcastResource::cancelAction(),
            DeleteAction::make(),
        ];
    }
}

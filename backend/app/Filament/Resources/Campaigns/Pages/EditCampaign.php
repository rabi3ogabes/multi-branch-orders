<?php

namespace App\Filament\Resources\Campaigns\Pages;

use App\Domain\Marketing\Models\Campaign;
use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Support\MarketingForm;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * @property Campaign $record
 */
class EditCampaign extends EditRecord
{
    protected static string $resource = CampaignResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->record;

        return [
            ...$data,
            'trigger' => $record->trigger->value,
            'params' => CampaignResource::paramsToForm($record->trigger, $record->params ?? []),
            'reward' => MarketingForm::rewardToForm($record->reward),
            'copy' => MarketingForm::copyToForm($record->copy),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = CampaignResource::dehydrate($data, $this->record->trigger);
        unset($data['trigger'], $data['brand_id'], $data['company_id']);

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label(__('marketing.admin.campaigns.delete_override')),
        ];
    }
}

<?php

namespace App\Filament\Resources\LoyaltyPartners\Pages;

use App\Domain\Loyalty\Models\LoyaltyPartner;
use App\Filament\Resources\LoyaltyPartners\LoyaltyPartnerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLoyaltyPartners extends ManageRecords
{
    protected static string $resource = LoyaltyPartnerResource::class;

    public function getSubheading(): string
    {
        return __('loyalty.partners.admin.subheading');
    }

    protected function getHeaderActions(): array
    {
        $secret = null;

        return [
            CreateAction::make()
                ->label(__('loyalty.partners.admin.create'))
                ->mutateDataUsing(function (array $data) use (&$secret): array {
                    $secret = LoyaltyPartner::newSecret();

                    return [...$data, 'company_id' => LoyaltyPartnerResource::user()?->company_id, 'key' => LoyaltyPartner::newKey(), 'secret' => $secret];
                })
                ->after(function (LoyaltyPartner $record) use (&$secret): void {
                    LoyaltyPartnerResource::showSecret($record, (string) $secret);
                }),
        ];
    }
}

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
        return 'Your other systems that share the points balance, by the customer\'s phone: points earned there count here, and points from here can be spent there.';
    }

    protected function getHeaderActions(): array
    {
        $secret = null;

        return [
            CreateAction::make()
                ->label('Connect a partner')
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

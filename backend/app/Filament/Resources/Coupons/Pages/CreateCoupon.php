<?php

namespace App\Filament\Resources\Coupons\Pages;

use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Filament\Resources\Coupons\CouponResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCoupon extends CreateRecord
{
    protected static string $resource = CouponResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = CouponResource::user();
        abort_unless($user !== null && MarketingAccess::canManage($user, (int) $user->company_id, isset($data['brand_id']) ? (int) $data['brand_id'] : null), 403);

        return EditCoupon::normalise([...$data, 'company_id' => $user->company_id, 'reason' => 'campaign']);
    }
}

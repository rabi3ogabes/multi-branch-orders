<?php

namespace App\Filament\Resources\Coupons\Pages;

use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Domain\Orders\Enums\CouponType;
use App\Filament\Resources\Coupons\CouponResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCoupon extends EditRecord
{
    protected static string $resource = CouponResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $user = CouponResource::user();
        abort_unless($user !== null && MarketingAccess::canManage($user, (int) $user->company_id, isset($data['brand_id']) ? (int) $data['brand_id'] : null), 403);

        return self::normalise($data);
    }

    /**
     * Types without a value store 0; a code without a brand can't keep a
     * branch or item scope.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalise(array $data): array
    {
        $type = $data['type'] instanceof CouponType ? $data['type'] : CouponType::from((string) $data['type']);
        if ($type === CouponType::Fixed) {
            $data['value'] = (int) ($data['amount'] ?? 0);
        } elseif (! $type->usesValue()) {
            $data['value'] = 0;
        }
        unset($data['amount']);
        if (empty($data['brand_id'])) {
            $data['brand_id'] = null;
            $data['branch_id'] = null;
            $data['product_ids'] = null;
            $data['category_ids'] = null;
        }
        $data['min_subtotal'] = (int) ($data['min_subtotal'] ?? 0);

        return $data;
    }
}

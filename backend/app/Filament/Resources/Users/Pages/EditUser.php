<?php

namespace App\Filament\Resources\Users\Pages;

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\UserType;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function afterSave(): void
    {
        /** @var User $user */
        $user = $this->record;
        UserResource::applyRole($user, $this->data['role'] ?? null);

        // HQ corrects a customer's date of birth (customers set it only once).
        if ($user->type === UserType::Customer && array_key_exists('customer_birthday', $this->data ?? [])) {
            $birthday = $this->data['customer_birthday'];
            Customer::for($user)->forceFill(['birthday' => is_string($birthday) && $birthday !== '' ? substr($birthday, 0, 10) : null])->save();
        }
    }
}

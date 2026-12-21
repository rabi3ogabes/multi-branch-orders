<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * "My profile", from the user menu: the signed-in account's name and email,
 * and a new password. Changing the email or the password asks for the
 * current password first. Opens inside the panel, beside the menu.
 */
class EditProfile extends BaseEditProfile
{
    public function getTitle(): string
    {
        return __('admin_profile.title');
    }

    public function getSubheading(): string
    {
        return __('admin_profile.subheading');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin_profile.details'))
                ->description(__('admin_profile.details_hint'))
                ->icon('heroicon-o-user-circle')
                ->schema([
                    $this->getNameFormComponent(),
                    $this->getEmailFormComponent(),
                ]),
            Section::make(__('admin_profile.password'))
                ->description(__('admin_profile.password_hint'))
                ->icon('heroicon-o-lock-closed')
                ->schema([
                    $this->getPasswordFormComponent(),
                    $this->getPasswordConfirmationFormComponent(),
                    $this->getCurrentPasswordFormComponent(),
                ]),
        ]);
    }
}

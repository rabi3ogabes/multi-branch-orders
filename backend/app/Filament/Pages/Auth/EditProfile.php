<?php

namespace App\Filament\Pages\Auth;

use App\Domain\Identity\Impersonation\Impersonation;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * "My profile", from the user menu: the signed-in account's name and email,
 * and a new password. Changing the email or the password asks for the
 * current password first. Opens inside the panel, beside the menu.
 *
 * Read-only while an HQ admin views as someone else: the account is theirs
 * to look at, not to change.
 */
class EditProfile extends BaseEditProfile
{
    public function getTitle(): string
    {
        return __('admin_profile.title');
    }

    public function getSubheading(): string
    {
        return $this->isViewingAsSomeoneElse()
            ? __('admin_impersonation.profile_locked')
            : __('admin_profile.subheading');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->disabled($this->isViewingAsSomeoneElse())
            ->components([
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

    public function save(): void
    {
        if ($this->isViewingAsSomeoneElse()) {
            Notification::make()
                ->title(__('admin_impersonation.profile_refused'))
                ->body(__('admin_impersonation.profile_locked'))
                ->danger()
                ->send();

            return;
        }

        parent::save();
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->disabled($this->isViewingAsSomeoneElse());
    }

    private function isViewingAsSomeoneElse(): bool
    {
        return app(Impersonation::class)->isActive();
    }
}

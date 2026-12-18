<?php

namespace App\Filament\Pages\Auth;

use App\Domain\Demo\DemoAccounts;
use Filament\Actions\Action;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\View\PanelsRenderHook;

/**
 * The panel's sign-in page. On a demo site it adds one button per demo
 * account: a press fills in that account's email and password and signs in.
 */
class Login extends BaseLogin
{
    /**
     * Signs in as the demo account at [$index]: fills in its email and
     * password and submits, like a person would. Nothing outside demo sites.
     */
    public function demoLogin(int $index): void
    {
        $account = DemoAccounts::enabled() ? (DemoAccounts::admins()[$index] ?? null) : null;
        if ($account === null) {
            return;
        }

        $this->form->fill([
            'email' => $account['email'],
            'password' => $account['password'],
            'remember' => true,
        ]);

        if ($this->authenticate() !== null) {
            $this->redirectIntended(Filament::getUrl());
        }
    }

    public function content(Schema $schema): Schema
    {
        $components = [
            RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE),
            $this->getFormContentComponent(),
            $this->getMultiFactorChallengeFormContentComponent(),
            RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER),
        ];

        $accounts = DemoAccounts::enabled() ? DemoAccounts::admins() : [];
        if ($accounts === []) {
            return $schema->components($components);
        }

        $actions = [];
        foreach ($accounts as $i => $account) {
            $actions[] = Action::make('demo'.$i)
                ->label(__('demo.as', ['role' => __('demo.roles.'.$account['role'])]))
                ->tooltip($account['name'].' · '.$account['email'])
                ->icon('heroicon-o-bolt')
                ->color('gray')
                ->action(fn () => $this->demoLogin($i));
        }

        return $schema->components([
            ...$components,
            Section::make(__('demo.title'))
                ->description(__('demo.admin_hint'))
                ->icon('heroicon-o-sparkles')
                ->compact()
                ->schema([
                    Actions::make($actions)->alignment(Alignment::Center)->fullWidth(),
                ]),
        ]);
    }
}

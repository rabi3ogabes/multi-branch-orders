<?php

namespace App\Filament\Pages\Auth;

use App\Domain\Demo\DemoAccounts;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;

/**
 * The panel's sign-in page. On a demo site it adds the demo accounts: HQ
 * and the brand manager as buttons, then every branch's manager behind a
 * brand → branch picker. A press fills in that account's email and
 * password and signs in.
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

        // HQ and the brand manager as buttons; branch managers behind a
        // brand → branch picker, so the card stays calm with many branches.
        $company = [];
        $brands = [];
        foreach ($accounts as $i => $account) {
            $entry = ['index' => $i, 'name' => $account['name'], 'role' => $account['role'], 'branch' => $account['branch']];
            if ($account['brand'] === null) {
                $company[] = $entry;
            } else {
                $brands[$account['brand']][] = $entry;
            }
        }

        return $schema->components([
            ...$components,
            View::make('filament.auth.demo-accounts')->viewData(['company' => $company, 'brands' => $brands]),
        ]);
    }
}

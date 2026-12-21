<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Impersonation\Impersonation;
use App\Filament\Resources\Users\UserResource;
use App\Http\Controllers\Controller;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;

/**
 * "Back to my account" from the bar across the top: the HQ admin's own
 * session again, on the users list they started from. Outside the panel's
 * auth middleware on purpose, so it still works if the viewed account lost
 * its access meanwhile.
 */
class LeaveImpersonationController extends Controller
{
    public function __invoke(Impersonation $impersonation): RedirectResponse
    {
        if (! $impersonation->isActive()) {
            return redirect()->to(Filament::getUrl() ?? url('/admin'));
        }

        $user = $impersonation->stop();
        if ($user === null) {
            return redirect()->to(Filament::getLoginUrl() ?? url('/admin/login'));
        }

        Notification::make()
            ->title(__('admin_impersonation.welcome_back', ['name' => $user->name]))
            ->success()
            ->send();

        return redirect()->to(UserResource::getUrl('index', panel: 'admin'));
    }
}

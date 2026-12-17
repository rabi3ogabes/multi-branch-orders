<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Private channel authorisation. Apps authenticate at /api/broadcasting/auth
| with their Sanctum token (see bootstrap/app.php).
|
| branch.{id}  the branch's live order board (staff of that branch, managers, HQ)
| order.{id}   one order's live status (its customer, branch staff, its driver)
| driver.{id}  a driver's offers and trips (that driver only; the user id)
| dispatch.{id} HQ's dispatch alerts for a company (its HQ admins)
|
| Public (no authorisation): track.{token}, one order's tracking link
| (tracking.updated, tracking.driver). The token is the link's secret.
*/

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id): bool {
    return $user->id === $id;
});

Broadcast::channel('branch.{branchId}', function (User $user, int $branchId): bool {
    $branch = Branch::withoutGlobalScopes()->find($branchId);

    return $branch !== null && $user->can('operate', $branch);
});

Broadcast::channel('order.{orderId}', function (User $user, int $orderId): bool {
    $order = Order::withoutGlobalScopes()->find($orderId);

    return $order !== null && $user->can('view', $order);
});

Broadcast::channel('driver.{driverId}', function (User $user, int $driverId): bool {
    return $user->id === $driverId && $user->type === UserType::Driver;
});

Broadcast::channel('dispatch.{companyId}', function (User $user, int $companyId): bool {
    return $user->type === UserType::Staff
        && $user->company_id === $companyId
        && $user->hasRole(Role::HqAdmin->value);
});

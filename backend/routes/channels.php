<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Private channel authorisation. Apps authenticate at /api/broadcasting/auth
| with their Sanctum token (see bootstrap/app.php).
| Phase 2 adds branch.{id}, order.{id} and driver.{id}.
*/

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id): bool {
    return $user->id === $id;
});

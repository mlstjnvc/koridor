<?php

use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

// Any logged-in user may follow a match (players and spectators) and the lobby.
// Unknown matches fail route-model binding and are refused.
Broadcast::channel('match.{match}', fn (User $user, GameMatch $match) => true);
Broadcast::channel('lobby', fn (User $user) => true);

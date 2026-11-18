<?php

use App\Enums\MatchMode;
use App\Enums\MatchStatus;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('after login users land in the lobby', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('lobby', absolute: false));
});

test('the root and the old dashboard both lead to the lobby', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/')->assertRedirect(route('lobby'));
    $this->get('/dashboard')->assertRedirect(route('lobby'));
});

test('the lobby lists only active games', function () {
    Game::factory()->create(['name' => 'Luzeri pobedjuju']);
    Game::factory()->inactive()->create(['name' => 'Hidden']);

    $this->actingAs(User::factory()->create())
        ->get(route('lobby'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Lobby')
            ->has('games', 1)
            ->where('games.0.name', 'Luzeri pobedjuju')
            ->where('games.0.open_match', null));
});

test('the lobby shows the open match and whether the viewer is in it', function () {
    $creator = User::factory()->create();
    $match = GameMatch::factory()->waitingOnline(3, $creator)->create();

    $this->actingAs($creator)
        ->get(route('lobby'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('games.0.open_match.id', $match->id)
            ->where('games.0.open_match.status', 'waiting')
            ->where('games.0.open_match.mode', 'online')
            ->where('games.0.open_match.player_count', 3)
            ->where('games.0.open_match.seats_taken', 1)
            ->where('games.0.open_match.is_player', true));

    $this->actingAs(User::factory()->create())
        ->get(route('lobby'))
        ->assertInertia(fn (Assert $page) => $page->where('games.0.open_match.is_player', false));
});

test('finished matches do not appear as open', function () {
    GameMatch::factory()->inProgress(2)->create(['status' => MatchStatus::Finished]);

    $this->actingAs(User::factory()->create())
        ->get(route('lobby'))
        ->assertInertia(fn (Assert $page) => $page->where('games.0.open_match', null));
});

test('pass-and-play matches show in the lobby too', function () {
    GameMatch::factory()->inProgress(2, MatchMode::PassAndPlay)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('lobby'))
        ->assertInertia(fn (Assert $page) => $page->where('games.0.open_match.mode', 'pass_and_play'));
});

test('guests cannot see the lobby', function () {
    $this->get(route('lobby'))->assertRedirect(route('login'));
});

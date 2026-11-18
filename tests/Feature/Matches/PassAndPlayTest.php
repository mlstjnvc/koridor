<?php

use App\Domain\Game\Side;
use App\Enums\MatchMode;
use App\Enums\MatchStatus;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\User;
use Database\Seeders\GameSeeder;
use Inertia\Testing\AssertableInertia as Assert;

// ----------------------------------------------------------------------- seeded game

test('the seeder creates the active game "Luzeri pobedjuju" once', function () {
    $this->seed(GameSeeder::class);
    $this->seed(GameSeeder::class);

    expect(Game::count())->toBe(1)
        ->and(Game::first()->only(['name', 'slug', 'is_active', 'turn_seconds']))
        ->toBe(['name' => 'Luzeri pobedjuju', 'slug' => 'luzeri-pobedjuju', 'is_active' => true, 'turn_seconds' => 30]);
});

// ----------------------------------------------------------------------- game page

test('the game page shows the game and that no match is open', function () {
    $game = Game::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('games.show', $game))
        ->assertInertia(fn (Assert $page) => $page
            ->component('games/Show')
            ->where('game.name', $game->name)
            ->where('game.slug', $game->slug)
            ->where('openMatch', null));
});

test('the game page points to the open match', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('games.show', $match->game))
        ->assertInertia(fn (Assert $page) => $page
            ->where('openMatch.id', $match->id)
            ->where('openMatch.mode', 'online')
            ->where('openMatch.status', 'playing'));
});

test('inactive games are not reachable', function () {
    $game = Game::factory()->inactive()->create();

    $this->actingAs(User::factory()->create())->get(route('games.show', $game))->assertNotFound();
});

test('guests are sent to login', function () {
    $this->get(route('games.show', Game::factory()->create()))->assertRedirect(route('login'));
});

// ----------------------------------------------------------------------- starting pass-and-play

test('starting pass-and-play seats the user on every side and goes straight to the board', function (int $players, array $sides) {
    $game = Game::factory()->create();
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('games.matches.store', $game), [
        'mode' => 'pass_and_play',
        'player_count' => $players,
    ]);

    $match = GameMatch::sole();
    $response->assertRedirect(route('matches.show', $match));

    expect($match->mode)->toBe(MatchMode::PassAndPlay)
        ->and($match->status)->toBe(MatchStatus::Playing)
        ->and($match->player_count)->toBe($players)
        ->and($match->version)->toBe(1)
        ->and($match->created_by)->toBe($user->id)
        ->and($match->started_at)->not->toBeNull()
        ->and($match->turn_deadline_at)->toBeNull() // pass-and-play has no timer
        ->and($match->current_side)->toBe(Side::South)
        ->and($match->players->pluck('side')->map->value->all())->toBe($sides)
        ->and($match->players->pluck('user_id')->unique()->all())->toBe([$user->id]);
})->with([
    '2 players' => [2, ['south', 'north']],
    '3 players' => [3, ['south', 'west', 'north']],
    '4 players' => [4, ['south', 'west', 'north', 'east']],
]);

test('a second match cannot be started while one is open', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    $this->actingAs(User::factory()->create())
        ->from(route('games.show', $match->game))
        ->post(route('games.matches.store', $match->game), ['mode' => 'pass_and_play', 'player_count' => 2])
        ->assertRedirect(route('games.show', $match->game))
        ->assertSessionHasErrors('match');

    expect(GameMatch::count())->toBe(1);
});

test('starting a match validates its options', function (array $body, string $field) {
    $game = Game::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('games.matches.store', $game), $body)
        ->assertSessionHasErrors($field);
})->with([
    'too few players' => [['mode' => 'pass_and_play', 'player_count' => 1], 'player_count'],
    'too many players' => [['mode' => 'pass_and_play', 'player_count' => 5], 'player_count'],
    'unknown mode' => [['mode' => 'solo', 'player_count' => 2], 'mode'],
]);

// ----------------------------------------------------------------------- match page

test('the match page renders the board data for a player', function () {
    $match = GameMatch::factory()->inProgress(4, MatchMode::PassAndPlay)->create();

    $this->actingAs(User::find($match->created_by))
        ->get(route('matches.show', $match))
        ->assertInertia(fn (Assert $page) => $page
            ->component('matches/Show')
            ->where('match.data.id', $match->id)
            ->where('match.data.mode', 'pass_and_play')
            ->where('match.data.state.current', 'south')
            ->where('match.data.legal.pawn', ['e2', 'd1', 'f1'])
            ->has('match.data.legal.walls', 128)
            ->has('match.data.players', 4)
            ->where('controls', ['south', 'west', 'north', 'east']));
});

test('spectators see the match but control nothing', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('matches.show', $match))
        ->assertInertia(fn (Assert $page) => $page->where('controls', []));
});

test('the match is also available as JSON for resyncing clients', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    $this->actingAs(User::find($match->created_by))
        ->getJson(route('matches.show', $match))
        ->assertOk()
        ->assertJsonPath('data.id', $match->id)
        ->assertJsonPath('data.version', 1);
});

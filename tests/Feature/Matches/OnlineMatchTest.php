<?php

use App\Domain\Game\Side;
use App\Enums\MatchMode;
use App\Enums\MatchStatus;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// ----------------------------------------------------------------------- creating

test('creating an online match opens a waiting room with the creator on South', function (int $players) {
    $game = Game::factory()->create();
    $creator = User::factory()->create();

    $this->actingAs($creator)
        ->post(route('games.matches.store', $game), ['mode' => 'online', 'player_count' => $players])
        ->assertRedirect(route('games.show', $game));

    $match = GameMatch::sole();
    expect($match->mode)->toBe(MatchMode::Online)
        ->and($match->status)->toBe(MatchStatus::Waiting)
        ->and($match->player_count)->toBe($players)
        ->and($match->state)->toBeNull()
        ->and($match->version)->toBe(0)
        ->and($match->players)->toHaveCount(1)
        ->and($match->players[0]->user_id)->toBe($creator->id)
        ->and($match->players[0]->side)->toBe(Side::South);
})->with([2, 3, 4]);

test('the game page shows the waiting room', function () {
    $creator = User::factory()->create(['name' => 'Ana']);
    $match = GameMatch::factory()->waitingOnline(2, $creator)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('games.show', $match->game))
        ->assertInertia(fn (Assert $page) => $page
            ->component('games/Show')
            ->where('openMatch.id', $match->id)
            ->where('openMatch.status', 'waiting')
            ->where('openMatch.players', [['side' => 'south', 'name' => 'Ana']])
            ->where('openMatch.is_player', false)
            ->where('openMatch.is_creator', false)
            ->where('openMatch.can_join', true));
});

// ----------------------------------------------------------------------- joining

test('joining takes the next free seat in turn order', function () {
    $match = GameMatch::factory()->waitingOnline(4)->create();
    $joiners = User::factory()->count(2)->create();

    foreach ($joiners as $user) {
        $this->actingAs($user)->post(route('matches.join', $match))->assertRedirect(route('games.show', $match->game));
    }

    expect($match->players()->get()->map(fn ($p) => $p->side->value)->all())->toBe(['south', 'west', 'north'])
        ->and($match->refresh()->status)->toBe(MatchStatus::Waiting);
});

test('the match starts when the last seat is filled', function () {
    $match = GameMatch::factory()->waitingOnline(3)->create();
    [$second, $third] = User::factory()->count(2)->create();

    $this->actingAs($second)->post(route('matches.join', $match));
    $this->actingAs($third)->post(route('matches.join', $match))
        ->assertRedirect(route('matches.show', $match));

    $match->refresh();
    expect($match->status)->toBe(MatchStatus::Playing)
        ->and($match->version)->toBe(1)
        ->and($match->started_at)->not->toBeNull()
        ->and($match->current_side)->toBe(Side::South)
        ->and($match->state['players'])->toBe(['south', 'west', 'north'])
        ->and($match->state['walls_left'])->toBe(['south' => 6, 'west' => 6, 'north' => 6]);
});

test('a user cannot take two seats in an online match', function () {
    $creator = User::factory()->create();
    $match = GameMatch::factory()->waitingOnline(3, $creator)->create();

    $this->actingAs($creator)
        ->post(route('matches.join', $match))
        ->assertSessionHasErrors('match');

    expect($match->players()->count())->toBe(1);
});

test('nobody can join a full or running match', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    $this->actingAs(User::factory()->create())
        ->post(route('matches.join', $match))
        ->assertSessionHasErrors('match');
});

test('nobody can join a pass-and-play match', function () {
    $match = GameMatch::factory()->inProgress(2, MatchMode::PassAndPlay)->create();

    $this->actingAs(User::factory()->create())
        ->post(route('matches.join', $match))
        ->assertSessionHasErrors('match');
});

test('a join that arrives after the last seat was taken is refused', function () {
    // e.g. the loser of a race for the last seat (joins are serialised by a row lock;
    // the (match, side) unique index is the backstop).
    $match = GameMatch::factory()->waitingOnline(2)->create();
    $match->players()->create(['user_id' => User::factory()->create()->id, 'side' => Side::North]);

    $this->actingAs(User::factory()->create())
        ->post(route('matches.join', $match))
        ->assertSessionHasErrors('match');

    expect($match->players()->count())->toBe(2);
});

// ----------------------------------------------------------------------- the board while waiting

test('opening the board of a waiting match leads back to the waiting room', function () {
    $match = GameMatch::factory()->waitingOnline(2)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('matches.show', $match))
        ->assertRedirect(route('games.show', $match->game));
});

test('a started online match gives each player only their own side', function () {
    $match = GameMatch::factory()->inProgress(2)->create();
    $north = $match->players()->where('side', Side::North)->first()->user;

    $this->actingAs($north)
        ->get(route('matches.show', $match))
        ->assertInertia(fn (Assert $page) => $page->where('controls', ['north']));
});

<?php

use App\Domain\Game\Side;
use App\Enums\MatchMode;
use App\Enums\MatchStatus;
use App\Enums\MoveType;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\MatchMove;
use App\Models\User;
use Illuminate\Database\QueryException;

function userOn(GameMatch $match, Side $side): User
{
    return $match->players()->where('side', $side)->firstOrFail()->user;
}

function submit(GameMatch $match, User $user, array $body)
{
    return test()->actingAs($user)->postJson(route('matches.moves.store', $match), $body);
}

// ----------------------------------------------------------------------- happy paths

test('the player on turn can move their pawn', function () {
    $match = GameMatch::factory()->inProgress(2)->create();
    $south = userOn($match, Side::South);

    submit($match, $south, ['type' => 'pawn', 'to' => 'e2', 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.status', 'playing')
        ->assertJsonPath('data.state.pawns.south', 'e2')
        ->assertJsonPath('data.state.current', 'north')
        ->assertJsonPath('data.state.turn', 2)
        // legal moves are for the player now on turn
        ->assertJsonPath('data.legal.pawn', ['e8', 'd9', 'f9'])
        ->assertJsonCount(128, 'data.legal.walls');

    $match->refresh();
    expect($match->version)->toBe(2)
        ->and($match->current_side)->toBe(Side::North)
        ->and($match->moves)->toHaveCount(1)
        ->and($match->moves[0]->only(['turn', 'notation', 'user_id']))
        ->toBe(['turn' => 1, 'notation' => 'e2', 'user_id' => $south->id])
        ->and($match->moves[0]->type)->toBe(MoveType::Pawn)
        ->and($match->moves[0]->side)->toBe(Side::South);
});

test('the player on turn can place a wall', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    submit($match, userOn($match, Side::South), ['type' => 'wall', 'wall' => 'e8h', 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.state.walls', ['e8h'])
        ->assertJsonPath('data.state.walls_left.south', 9);

    expect($match->moves()->first()->type)->toBe(MoveType::Wall)
        ->and($match->moves()->first()->notation)->toBe('e8h');
});

test('in pass-and-play one user plays every side in turn', function () {
    $match = GameMatch::factory()->inProgress(3, MatchMode::PassAndPlay)->create();
    $user = User::find($match->created_by);

    submit($match, $user, ['type' => 'pawn', 'to' => 'e2', 'version' => 1])->assertOk();
    submit($match, $user, ['type' => 'pawn', 'to' => 'b5', 'version' => 2])->assertOk();
    submit($match, $user, ['type' => 'pawn', 'to' => 'e8', 'version' => 3])
        ->assertOk()
        ->assertJsonPath('data.state.current', 'south');

    expect($match->moves()->pluck('side')->map->value->all())->toBe(['south', 'west', 'north']);
});

test('reaching the goal finishes the match', function () {
    $match = GameMatch::factory()->inProgress(2)->create();
    $match->update(['state' => [...$match->state, 'pawns' => ['south' => 'e8', 'north' => 'a9']]]);

    submit($match, userOn($match, Side::South), ['type' => 'pawn', 'to' => 'e9', 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.status', 'finished')
        ->assertJsonPath('data.winner', 'south')
        ->assertJsonPath('data.legal', ['pawn' => [], 'walls' => []]);

    $match->refresh();
    expect($match->status)->toBe(MatchStatus::Finished)
        ->and($match->winner_side)->toBe(Side::South)
        ->and($match->finished_at)->not->toBeNull();

    submit($match, userOn($match, Side::North), ['type' => 'pawn', 'to' => 'a8', 'version' => 2])
        ->assertStatus(409)
        ->assertJsonPath('error', 'game_over');
});

test('automatic passes are written to the move log', function () {
    // Same position as EngineTest::trappedSouth — South is stuck after North moves.
    $match = GameMatch::factory()->inProgress(3)->create();
    $match->update(['current_side' => 'north', 'state' => [
        'players' => ['south', 'west', 'north'],
        'pawns' => ['south' => 'a1', 'west' => 'a3', 'north' => 'a2'],
        'walls' => ['a1v', 'a3v', 'a5v', 'a7v'],
        'walls_left' => ['south' => 0, 'west' => 2, 'north' => 2],
        'current' => 'north', 'status' => 'playing', 'winner' => null, 'turn' => 10,
    ]]);

    submit($match, userOn($match, Side::North), ['type' => 'wall', 'wall' => 'h8h', 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.state.current', 'west')
        ->assertJsonPath('data.passed', ['south']);

    $log = $match->moves()->get()->map(fn (MatchMove $m) => [$m->turn, $m->side->value, $m->type->value, $m->reason, $m->user_id === null]);
    expect($log->all())->toBe([
        [10, 'north', 'wall', null, false],
        [11, 'south', 'pass', MatchMove::REASON_NO_LEGAL_ACTION, true],
    ]);
});

// ----------------------------------------------------------------------- rejections

test('illegal moves are rejected with the engine reason and change nothing', function (array $body, string $code) {
    $match = GameMatch::factory()->inProgress(2)->create();
    $before = $match->state;

    submit($match, userOn($match, Side::South), [...$body, 'version' => 1])
        ->assertStatus(422)
        ->assertJsonPath('error', $code);

    $match->refresh();
    expect($match->state)->toBe($before)
        ->and($match->version)->toBe(1)
        ->and($match->moves()->count())->toBe(0);
})->with([
    'two squares' => [['type' => 'pawn', 'to' => 'e3'], 'illegal_pawn_move'],
    'diagonal' => [['type' => 'pawn', 'to' => 'd2'], 'illegal_pawn_move'],
    'wall off board' => [['type' => 'wall', 'wall' => 'i5h'], 'wall_out_of_bounds'],
]);

test('overlapping and crossing walls are rejected', function () {
    $match = GameMatch::factory()->inProgress(2)->create();
    submit($match, userOn($match, Side::South), ['type' => 'wall', 'wall' => 'e5h', 'version' => 1])->assertOk();

    $north = userOn($match, Side::North);
    submit($match, $north, ['type' => 'wall', 'wall' => 'f5h', 'version' => 2])->assertStatus(422)->assertJsonPath('error', 'wall_overlap');
    submit($match, $north, ['type' => 'wall', 'wall' => 'e5v', 'version' => 2])->assertStatus(422)->assertJsonPath('error', 'wall_crosses');
});

test('moving out of turn is a conflict', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    submit($match, userOn($match, Side::North), ['type' => 'pawn', 'to' => 'e8', 'version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('error', 'not_your_turn');
});

test('users who are not in the match are forbidden', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    submit($match, User::factory()->create(), ['type' => 'pawn', 'to' => 'e2', 'version' => 1])
        ->assertForbidden()
        ->assertJsonPath('error', 'not_a_player');
});

test('guests are unauthenticated', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    $this->postJson(route('matches.moves.store', $match), ['type' => 'pawn', 'to' => 'e2', 'version' => 1])
        ->assertUnauthorized();
});

test('a stale version is a conflict', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    submit($match, userOn($match, Side::South), ['type' => 'pawn', 'to' => 'e2', 'version' => 0])
        ->assertStatus(409)
        ->assertJsonPath('error', 'version_conflict')
        ->assertJsonPath('version', 1);
});

test('a double submit applies the move only once', function () {
    $match = GameMatch::factory()->inProgress(2, MatchMode::PassAndPlay)->create();
    $user = User::find($match->created_by);

    submit($match, $user, ['type' => 'pawn', 'to' => 'e2', 'version' => 1])->assertOk();
    // Same request again (e.g. a double tap): North is on turn now, but the version is stale.
    submit($match, $user, ['type' => 'pawn', 'to' => 'e2', 'version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('error', 'version_conflict');

    expect($match->moves()->count())->toBe(1)
        ->and($match->refresh()->version)->toBe(2);
});

test('a duplicate move-log write is reported as a version conflict, not a server error', function () {
    // Simulates a race the row lock should prevent: the log already holds an entry for turn 1.
    $match = GameMatch::factory()->inProgress(2)->create();
    $match->moves()->create(['turn' => 1, 'side' => Side::South, 'type' => MoveType::Pawn, 'notation' => 'e2']);

    submit($match, userOn($match, Side::South), ['type' => 'pawn', 'to' => 'e2', 'version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('error', 'version_conflict');

    expect($match->refresh()->version)->toBe(1)->and($match->moves()->count())->toBe(1);
});

test('moves are refused while the match is not accepting them', function (MatchStatus $status, string $code) {
    $match = GameMatch::factory()->inProgress(2)->create(['status' => $status]);

    submit($match, userOn($match, Side::South), ['type' => 'pawn', 'to' => 'e2', 'version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('error', $code);
})->with([
    'waiting' => [MatchStatus::Waiting, 'match_not_started'],
    'awaiting extension vote' => [MatchStatus::AwaitingExtension, 'awaiting_extension'],
]);

test('an extended turn still accepts the move', function () {
    $match = GameMatch::factory()->inProgress(2)->create(['status' => MatchStatus::ExtendedTurn]);

    submit($match, userOn($match, Side::South), ['type' => 'pawn', 'to' => 'e2', 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.status', 'playing');
});

test('malformed requests fail validation', function (array $body, string $field) {
    $match = GameMatch::factory()->inProgress(2)->create();

    submit($match, userOn($match, Side::South), $body)
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    'unknown type' => [['type' => 'jump', 'version' => 1], 'type'],
    'pawn without square' => [['type' => 'pawn', 'version' => 1], 'to'],
    'bad square' => [['type' => 'pawn', 'to' => 'j1', 'version' => 1], 'to'],
    'wall without notation' => [['type' => 'wall', 'version' => 1], 'wall'],
    'bad wall' => [['type' => 'wall', 'wall' => 'e5x', 'version' => 1], 'wall'],
    'missing version' => [['type' => 'pawn', 'to' => 'e2'], 'version'],
]);

// ----------------------------------------------------------------------- database invariants

test('a game can have only one unfinished match at a time', function () {
    $game = Game::factory()->create();
    GameMatch::factory()->for($game)->create();

    expect(fn () => GameMatch::factory()->for($game)->create())->toThrow(QueryException::class);
});

test('a new match can start once the previous one is finished', function () {
    $game = Game::factory()->create();
    GameMatch::factory()->for($game)->create(['status' => MatchStatus::Finished]);
    GameMatch::factory()->for($game)->create(['status' => MatchStatus::Finished]);

    GameMatch::factory()->for($game)->create();

    expect($game->matches()->count())->toBe(3)
        ->and($game->openMatch)->not->toBeNull();
});

test('the move log rejects a second entry for the same turn', function () {
    $match = GameMatch::factory()->inProgress(2)->create();
    $match->moves()->create(['turn' => 1, 'side' => Side::South, 'type' => MoveType::Pawn, 'notation' => 'e2']);

    expect(fn () => $match->moves()->create(['turn' => 1, 'side' => Side::South, 'type' => MoveType::Pawn, 'notation' => 'd1']))
        ->toThrow(QueryException::class);
});

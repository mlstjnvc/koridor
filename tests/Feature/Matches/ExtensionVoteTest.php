<?php

use App\Actions\Matches\ResolveExtensionVote;
use App\Actions\Matches\TimeOutTurn;
use App\Domain\Game\Side;
use App\Enums\MatchStatus;
use App\Enums\MoveType;
use App\Events\MatchUpdated;
use App\Jobs\CloseExtensionVote;
use App\Jobs\EnforceTurnTimeout;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\MatchMove;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Carbon::setTestNow('2026-11-18 12:00:00');
    config(['game.extension_vote_seconds' => 30]);
    Queue::fake();
});

/** Online match with $players seats whose first turn (South) has just timed out at 12:00:30. */
function timedOut(int $players = 3): GameMatch
{
    $game = Game::factory()->create(['turn_seconds' => 30]);
    test()->actingAs(User::factory()->create())->post(route('games.matches.store', $game), ['mode' => 'online', 'player_count' => $players]);
    $match = GameMatch::sole();
    for ($i = 1; $i < $players; $i++) {
        test()->actingAs(User::factory()->create())->post(route('matches.join', $match));
    }

    Carbon::setTestNow('2026-11-18 12:00:30');
    app(TimeOutTurn::class)($match->id, 1);

    return $match->refresh();
}

function seat(GameMatch $match, Side $side): User
{
    return $match->players()->where('side', $side)->firstOrFail()->user;
}

function vote(GameMatch $match, Side $side, string $decision)
{
    return test()->actingAs(seat($match, $side))
        ->postJson(route('matches.extension-votes.store', $match), ['decision' => $decision]);
}

// ----------------------------------------------------------------------- opening the vote

test('a timeout opens a vote for every other player and schedules its close', function () {
    $match = timedOut(3);

    expect($match->status)->toBe(MatchStatus::AwaitingExtension);
    Queue::assertPushed(CloseExtensionVote::class, fn (CloseExtensionVote $job) => $job->matchId === $match->id && $job->turn === 1
        && $job->delay->toDateTimeString() === '2026-11-18 12:01:00');

    $this->actingAs(seat($match, Side::West))
        ->getJson(route('matches.show', $match))
        ->assertJsonPath('data.extension', [
            'side' => 'south',
            'deadline' => '2026-11-18T12:01:00+00:00',
            'seconds' => 30,
            'votes' => [['side' => 'west', 'decision' => null], ['side' => 'north', 'decision' => null]],
        ]);
});

// ----------------------------------------------------------------------- voting

test('a vote is recorded and broadcast while others are still deciding', function () {
    $match = timedOut(3);
    Event::fake([MatchUpdated::class]);

    vote($match, Side::West, 'approve')
        ->assertOk()
        ->assertJsonPath('data.status', 'awaiting_extension')
        ->assertJsonPath('data.extension.votes', [['side' => 'west', 'decision' => 'approve'], ['side' => 'north', 'decision' => null]]);

    Event::assertDispatched(MatchUpdated::class);
});

test('when everyone approves the timed-out player gets an untimed turn', function () {
    $match = timedOut(3);

    vote($match, Side::West, 'approve');
    vote($match, Side::North, 'approve')
        ->assertOk()
        ->assertJsonPath('data.status', 'extended_turn')
        ->assertJsonPath('data.state.current', 'south')
        ->assertJsonPath('data.turn_deadline_at', null)
        ->assertJsonPath('data.extension', null);

    // South may now move with no time limit; the next turn is timed again.
    Carbon::setTestNow('2026-11-18 12:20:00');
    $this->actingAs(seat($match, Side::South))
        ->postJson(route('matches.moves.store', $match), ['type' => 'pawn', 'to' => 'e2', 'version' => $match->refresh()->version])
        ->assertOk()
        ->assertJsonPath('data.status', 'playing')
        ->assertJsonPath('data.state.current', 'west')
        ->assertJsonPath('data.turn_deadline_at', '2026-11-18T12:20:30+00:00');
});

test('a single decline passes the turn to the next player', function () {
    $match = timedOut(3);

    vote($match, Side::West, 'approve');
    vote($match, Side::North, 'decline')
        ->assertOk()
        ->assertJsonPath('data.status', 'playing')
        ->assertJsonPath('data.state.current', 'west')
        ->assertJsonPath('data.state.turn', 2)
        ->assertJsonPath('data.state.pawns.south', 'e1')       // South did not move
        ->assertJsonPath('data.turn_deadline_at', '2026-11-18T12:01:00+00:00'); // West's clock starts now

    $pass = $match->moves()->sole();
    expect($pass->type)->toBe(MoveType::Pass)
        ->and($pass->side)->toBe(Side::South)
        ->and($pass->turn)->toBe(1)
        ->and($pass->reason)->toBe(MatchMove::REASON_EXTENSION_DECLINED)
        ->and($pass->user_id)->toBeNull();
    Queue::assertPushed(EnforceTurnTimeout::class, fn (EnforceTurnTimeout $job) => $job->turn === 2);
});

test('in a 2-player match the one opponent decides alone', function () {
    $match = timedOut(2);

    vote($match, Side::North, 'approve')->assertJsonPath('data.status', 'extended_turn');
});

test('the timed-out player and spectators cannot vote', function () {
    $match = timedOut(3);

    vote($match, Side::South, 'approve')->assertForbidden()->assertJsonPath('error', 'not_a_voter');
    $this->actingAs(User::factory()->create())
        ->postJson(route('matches.extension-votes.store', $match), ['decision' => 'approve'])
        ->assertForbidden();
});

test('each player votes once', function () {
    $match = timedOut(3);

    vote($match, Side::West, 'approve')->assertOk();
    vote($match, Side::West, 'decline')->assertStatus(409)->assertJsonPath('error', 'already_voted');

    expect($match->refresh()->status)->toBe(MatchStatus::AwaitingExtension);
});

test('votes are refused when no vote is open', function () {
    $match = timedOut(2);
    vote($match, Side::North, 'approve'); // resolved → extended turn

    vote($match, Side::North, 'approve')->assertStatus(409)->assertJsonPath('error', 'no_vote_open');
});

test('the vote decision is validated', function () {
    $match = timedOut(2);

    vote($match, Side::North, 'maybe')->assertStatus(422)->assertJsonValidationErrors('decision');
});

// ----------------------------------------------------------------------- the window closes

test('silence counts as approval when the window closes', function () {
    $match = timedOut(3);
    vote($match, Side::West, 'approve'); // North never votes

    Carbon::setTestNow('2026-11-18 12:01:00');
    (new CloseExtensionVote($match->id, 1))->handle(app(ResolveExtensionVote::class));

    $match->refresh();
    expect($match->status)->toBe(MatchStatus::ExtendedTurn)
        ->and($match->current_side)->toBe(Side::South)
        ->and($match->vote_deadline_at)->toBeNull();
});

test('the close job does nothing early, twice, or after the vote was decided', function () {
    $match = timedOut(3);
    $job = fn () => (new CloseExtensionVote($match->id, 1))->handle(app(ResolveExtensionVote::class));

    Carbon::setTestNow('2026-11-18 12:00:59');
    $job();
    expect($match->refresh()->status)->toBe(MatchStatus::AwaitingExtension);

    vote($match, Side::West, 'decline'); // decided: turn passed to West
    Carbon::setTestNow('2026-11-18 12:01:00');
    $job();
    expect($match->refresh()->status)->toBe(MatchStatus::Playing)
        ->and($match->current_side)->toBe(Side::West);
});

test('a vote after the window closed is refused and the silence rule applies', function () {
    $match = timedOut(3);

    Carbon::setTestNow('2026-11-18 12:01:01'); // the close job has not run yet
    vote($match, Side::West, 'decline')
        ->assertStatus(409)
        ->assertJsonPath('error', 'vote_closed');

    expect($match->refresh()->status)->toBe(MatchStatus::ExtendedTurn);
});

test('a decline that hands the turn to a player with no legal action skips them too', function () {
    // Column a is walled off from b (a1v…a7v). West (a1, no walls) has North on a2 and South on a3
    // above it: no step, no jump, no sidestep — but every pawn still has a route to its goal.
    $match = timedOut(3);
    $match->update(['state' => [
        ...$match->state,
        'pawns' => ['south' => 'a3', 'west' => 'a1', 'north' => 'a2'],
        'walls' => ['a1v', 'a3v', 'a5v', 'a7v'],
        'walls_left' => ['south' => 6, 'west' => 0, 'north' => 6],
    ]]);

    vote($match, Side::West, 'decline')->assertOk();

    $match->refresh();
    expect($match->current_side)->toBe(Side::North)
        ->and($match->state['turn'])->toBe(3)
        ->and($match->moves()->get()->map(fn ($m) => [$m->turn, $m->side->value, $m->reason])->all())
        ->toBe([[1, 'south', MatchMove::REASON_EXTENSION_DECLINED], [2, 'west', MatchMove::REASON_NO_LEGAL_ACTION]]);
});

test('pass-and-play never has a vote', function () {
    $game = Game::factory()->create();
    $this->actingAs(User::factory()->create())->post(route('games.matches.store', $game), ['mode' => 'pass_and_play', 'player_count' => 2]);
    $match = GameMatch::sole();

    expect($match->turn_deadline_at)->toBeNull();
    $this->actingAs(User::find($match->created_by))
        ->postJson(route('matches.extension-votes.store', $match), ['decision' => 'approve'])
        ->assertStatus(409)
        ->assertJsonPath('error', 'no_vote_open');
});

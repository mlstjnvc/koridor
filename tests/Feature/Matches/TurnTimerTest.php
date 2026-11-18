<?php

use App\Actions\Matches\TimeOutTurn;
use App\Domain\Game\Side;
use App\Enums\MatchStatus;
use App\Events\MatchUpdated;
use App\Jobs\EnforceTurnTimeout;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\User;
use Database\Seeders\GameSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Carbon::setTestNow('2026-11-18 12:00:00');
    config(['game.extension_vote_seconds' => 30]);
});

/** A started online 2-player match created through the real join flow (so the clock starts as in production). */
function startedOnline(int $turnSeconds = 30): GameMatch
{
    $game = Game::factory()->create(['turn_seconds' => $turnSeconds]);
    $creator = User::factory()->create();
    test()->actingAs($creator)->post(route('games.matches.store', $game), ['mode' => 'online', 'player_count' => 2]);
    $match = GameMatch::sole();
    test()->actingAs(User::factory()->create())->post(route('matches.join', $match));

    return $match->refresh();
}

function moveAs(GameMatch $match, Side $side, string $to)
{
    $user = $match->players()->where('side', $side)->firstOrFail()->user;

    return test()->actingAs($user)->postJson(route('matches.moves.store', $match), [
        'type' => 'pawn', 'to' => $to, 'version' => $match->refresh()->version,
    ]);
}

// ----------------------------------------------------------------------- the clock starts and restarts

test('an online match starts the first turn clock when the last seat fills', function () {
    Queue::fake();
    $match = startedOnline();

    expect($match->turn_deadline_at->toDateTimeString())->toBe('2026-11-18 12:00:30');
    Queue::assertPushed(EnforceTurnTimeout::class, fn (EnforceTurnTimeout $job) => $job->matchId === $match->id && $job->turn === 1
        && $job->delay->toDateTimeString() === '2026-11-18 12:00:30');
});

test('the turn length comes from the game', function () {
    Queue::fake();

    expect(startedOnline(45)->turn_deadline_at->toDateTimeString())->toBe('2026-11-18 12:00:45');
});

test('the seeded game takes its turn length from GAME_TURN_SECONDS', function () {
    config(['game.turn_seconds' => 20]);
    $this->seed(GameSeeder::class);

    expect(Game::sole()->turn_seconds)->toBe(20);
});

test('each move restarts the clock for the next player', function () {
    Queue::fake();
    $match = startedOnline();

    Carbon::setTestNow('2026-11-18 12:00:10');
    moveAs($match, Side::South, 'e2')->assertOk()
        ->assertJsonPath('data.turn_deadline_at', '2026-11-18T12:00:40+00:00');

    Queue::assertPushed(EnforceTurnTimeout::class, fn (EnforceTurnTimeout $job) => $job->turn === 2);
});

test('pass-and-play has no clock', function () {
    Queue::fake();
    $game = Game::factory()->create();
    $this->actingAs(User::factory()->create())->post(route('games.matches.store', $game), ['mode' => 'pass_and_play', 'player_count' => 2]);
    $match = GameMatch::sole();
    moveAs($match, Side::South, 'e2')->assertOk();

    expect($match->refresh()->turn_deadline_at)->toBeNull();
    Queue::assertNothingPushed();
});

test('a winning move stops the clock', function () {
    Queue::fake();
    $match = startedOnline();
    $match->update(['state' => [...$match->state, 'pawns' => ['south' => 'e8', 'north' => 'a9']]]);

    moveAs($match, Side::South, 'e9')->assertOk();

    expect($match->refresh()->turn_deadline_at)->toBeNull();
    Queue::assertPushed(EnforceTurnTimeout::class, 1); // only the first turn's
});

test('the payload carries a millisecond server clock for client offset correction', function () {
    Carbon::setTestNow('2026-11-18 12:00:00.250');
    Queue::fake();
    $match = startedOnline();

    $this->actingAs(User::find($match->created_by))
        ->getJson(route('matches.show', $match))
        ->assertJsonPath('data.server_time', '2026-11-18T12:00:00.250+00:00');
});

// ----------------------------------------------------------------------- the deadline passes

test('when the deadline passes the job pauses the match for an extension vote', function () {
    Queue::fake();
    Event::fake([MatchUpdated::class]);
    $match = startedOnline();

    Carbon::setTestNow('2026-11-18 12:00:30');
    (new EnforceTurnTimeout($match->id, 1))->handle(app(TimeOutTurn::class));

    $match->refresh();
    expect($match->status)->toBe(MatchStatus::AwaitingExtension)
        ->and($match->turn_deadline_at)->toBeNull()
        ->and($match->vote_deadline_at->toDateTimeString())->toBe('2026-11-18 12:01:00')
        ->and($match->version)->toBe(2)
        ->and($match->current_side)->toBe(Side::South) // nobody's turn was skipped
        ->and($match->state['turn'])->toBe(1);
    Event::assertDispatched(MatchUpdated::class, fn (MatchUpdated $e) => $e->broadcastWith()['status'] === 'awaiting_extension');
});

test('a timeout job for a turn that already moved on does nothing', function () {
    Queue::fake();
    $match = startedOnline();
    moveAs($match, Side::South, 'e2')->assertOk();

    Carbon::setTestNow('2026-11-18 12:05:00');
    (new EnforceTurnTimeout($match->id, 1))->handle(app(TimeOutTurn::class));

    expect($match->refresh()->status)->toBe(MatchStatus::Playing);
});

test('a timeout job that runs early does nothing', function () {
    Queue::fake();
    $match = startedOnline();

    Carbon::setTestNow('2026-11-18 12:00:29');
    (new EnforceTurnTimeout($match->id, 1))->handle(app(TimeOutTurn::class));

    expect($match->refresh()->status)->toBe(MatchStatus::Playing);
});

test('a timeout job for a finished or deleted match does nothing', function () {
    Queue::fake();
    $match = startedOnline();
    $match->update(['status' => MatchStatus::Finished]);
    Carbon::setTestNow('2026-11-18 12:01:00');

    (new EnforceTurnTimeout($match->id, 1))->handle(app(TimeOutTurn::class));
    (new EnforceTurnTimeout(999999, 1))->handle(app(TimeOutTurn::class));

    expect($match->refresh()->status)->toBe(MatchStatus::Finished);
});

test('a move that arrives after the deadline is refused and pauses the match', function () {
    Queue::fake();
    $match = startedOnline();

    Carbon::setTestNow('2026-11-18 12:00:31'); // the job has not run yet
    moveAs($match, Side::South, 'e2')
        ->assertStatus(409)
        ->assertJsonPath('error', 'turn_timed_out');

    $match->refresh();
    expect($match->status)->toBe(MatchStatus::AwaitingExtension)
        ->and($match->state['pawns']['south'])->toBe('e1')
        ->and($match->moves()->count())->toBe(0);
});

test('a move just before the deadline is accepted', function () {
    Queue::fake();
    $match = startedOnline();

    Carbon::setTestNow('2026-11-18 12:00:29');
    moveAs($match, Side::South, 'e2')->assertOk();
});

test('an extended turn has no deadline, and the next turn is timed again', function () {
    Queue::fake();
    $match = startedOnline();
    $match->update(['status' => MatchStatus::ExtendedTurn, 'turn_deadline_at' => null]);

    Carbon::setTestNow('2026-11-18 12:10:00'); // long after the original deadline
    moveAs($match, Side::South, 'e2')->assertOk()->assertJsonPath('data.status', 'playing');

    expect($match->refresh()->turn_deadline_at->toDateTimeString())->toBe('2026-11-18 12:10:30');
});

test('the queue worker runs the real job end to end', function () {
    // No Queue::fake(): the test queue is "sync", so the job runs immediately (early → no-op).
    $match = startedOnline();
    expect($match->status)->toBe(MatchStatus::Playing);

    Carbon::setTestNow('2026-11-18 12:00:30');
    EnforceTurnTimeout::dispatchSync($match->id, 1);

    expect($match->refresh()->status)->toBe(MatchStatus::AwaitingExtension);
});

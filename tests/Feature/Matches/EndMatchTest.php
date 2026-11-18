<?php

use App\Domain\Game\Side;
use App\Enums\EndReason;
use App\Enums\MatchMode;
use App\Enums\MatchStatus;
use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;

// ----------------------------------------------------------------------- abandon (creator only)

test('the creator can abandon a running match', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    $this->actingAs(User::find($match->created_by))
        ->post(route('matches.abandon', $match))
        ->assertRedirect(route('games.show', $match->game));

    $match->refresh();
    expect($match->status)->toBe(MatchStatus::Finished)
        ->and($match->end_reason)->toBe(EndReason::Abandoned)
        ->and($match->winner_side)->toBeNull()
        ->and($match->finished_at)->not->toBeNull()
        ->and($match->version)->toBe(2)
        ->and($match->game->openMatch)->toBeNull();
});

test('the creator can abandon a waiting match and a pass-and-play match', function (string $kind) {
    $match = $kind === 'waiting'
        ? GameMatch::factory()->waitingOnline(3)->create()
        : GameMatch::factory()->inProgress(2, MatchMode::PassAndPlay)->create();

    $this->actingAs(User::find($match->created_by))->post(route('matches.abandon', $match));

    expect($match->refresh()->end_reason)->toBe(EndReason::Abandoned);
})->with(['waiting', 'pass_and_play']);

test('other players and spectators cannot abandon', function () {
    $match = GameMatch::factory()->inProgress(2)->create();
    $north = $match->players()->where('side', Side::North)->first()->user;

    $this->actingAs($north)->post(route('matches.abandon', $match))->assertForbidden();
    $this->actingAs(User::factory()->create())->post(route('matches.abandon', $match))->assertForbidden();

    expect($match->refresh()->status)->toBe(MatchStatus::Playing);
});

test('a finished match cannot be abandoned', function () {
    $match = GameMatch::factory()->inProgress(2)->create(['status' => MatchStatus::Finished, 'end_reason' => EndReason::Won]);

    $this->actingAs(User::find($match->created_by))
        ->post(route('matches.abandon', $match))
        ->assertSessionHasErrors('match');

    expect($match->refresh()->end_reason)->toBe(EndReason::Won);
});

test('moves are refused after a match is abandoned', function () {
    $match = GameMatch::factory()->inProgress(2)->create();
    $creator = User::find($match->created_by);
    $this->actingAs($creator)->post(route('matches.abandon', $match));

    $this->actingAs($creator)
        ->postJson(route('matches.moves.store', $match), ['type' => 'pawn', 'to' => 'e2', 'version' => 2])
        ->assertStatus(409)
        ->assertJsonPath('error', 'game_over');
});

test('a winning move records the end reason', function () {
    $match = GameMatch::factory()->inProgress(2)->create();
    $match->update(['state' => [...$match->state, 'pawns' => ['south' => 'e8', 'north' => 'a9']]]);

    $this->actingAs(User::find($match->created_by))
        ->postJson(route('matches.moves.store', $match), ['type' => 'pawn', 'to' => 'e9', 'version' => 1])
        ->assertJsonPath('data.end_reason', 'won');

    expect($match->refresh()->end_reason)->toBe(EndReason::Won);
});

// ----------------------------------------------------------------------- auto-end after inactivity

test('matches idle for longer than the limit are ended as inactive', function () {
    config(['game.inactivity_minutes' => 60]);
    $idle = GameMatch::factory()->inProgress(2)->create();
    $idleWaiting = GameMatch::factory()->waitingOnline(2)->create();
    $active = GameMatch::factory()->inProgress(2)->create();
    GameMatch::query()->whereKey([$idle->id, $idleWaiting->id])->update(['updated_at' => now()->subMinutes(61)]);
    GameMatch::query()->whereKey($active->id)->update(['updated_at' => now()->subMinutes(59)]);

    $this->artisan('matches:end-inactive')
        ->expectsOutputToContain('Ended 2 inactive match(es).')
        ->assertSuccessful();

    expect($idle->refresh()->end_reason)->toBe(EndReason::Inactive)
        ->and($idle->status)->toBe(MatchStatus::Finished)
        ->and($idleWaiting->refresh()->end_reason)->toBe(EndReason::Inactive)
        ->and($active->refresh()->status)->toBe(MatchStatus::Playing);
});

test('any change to a match counts as activity', function () {
    $match = GameMatch::factory()->inProgress(2, MatchMode::PassAndPlay)->create();
    GameMatch::query()->whereKey($match->id)->update(['updated_at' => now()->subMinutes(61)]);

    $this->actingAs(User::find($match->created_by))
        ->postJson(route('matches.moves.store', $match), ['type' => 'pawn', 'to' => 'e2', 'version' => 1])
        ->assertOk();

    $this->artisan('matches:end-inactive')->assertSuccessful();

    expect($match->refresh()->status)->toBe(MatchStatus::Playing);
});

test('the inactivity check is scheduled every minute', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'matches:end-inactive'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('* * * * *');
});

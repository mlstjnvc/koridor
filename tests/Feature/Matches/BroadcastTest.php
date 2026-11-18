<?php

use App\Domain\Game\Side;
use App\Enums\MatchMode;
use App\Events\LobbyUpdated;
use App\Events\MatchUpdated;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;

function seatUser(GameMatch $match, Side $side): User
{
    return $match->players()->where('side', $side)->firstOrFail()->user;
}

// ----------------------------------------------------------------------- what gets broadcast

test('a move broadcasts the new match state on the match channel', function () {
    Event::fake([MatchUpdated::class, LobbyUpdated::class]);
    $match = GameMatch::factory()->inProgress(2)->create();

    $this->actingAs(seatUser($match, Side::South))
        ->postJson(route('matches.moves.store', $match), ['type' => 'pawn', 'to' => 'e2', 'version' => 1])
        ->assertOk();

    Event::assertDispatched(MatchUpdated::class, function (MatchUpdated $e) use ($match) {
        $payload = $e->broadcastWith();

        return $e->broadcastOn() == [new PrivateChannel("match.{$match->id}")]
            && $e->broadcastAs() === 'match.updated'
            && $payload['version'] === 2
            && $payload['state']['pawns']['south'] === 'e2'
            && $payload['legal']['pawn'] === ['e8', 'd9', 'f9'];
    });
    // An ordinary move does not change anything the lobby shows.
    Event::assertNotDispatched(LobbyUpdated::class);
});

test('rejected moves broadcast nothing', function () {
    Event::fake([MatchUpdated::class]);
    $match = GameMatch::factory()->inProgress(2)->create();

    $this->actingAs(seatUser($match, Side::South))
        ->postJson(route('matches.moves.store', $match), ['type' => 'pawn', 'to' => 'e5', 'version' => 1])
        ->assertStatus(422);

    Event::assertNotDispatched(MatchUpdated::class);
});

test('a winning move also updates the lobby', function () {
    Event::fake([MatchUpdated::class, LobbyUpdated::class]);
    $match = GameMatch::factory()->inProgress(2)->create();
    $match->update(['state' => [...$match->state, 'pawns' => ['south' => 'e8', 'north' => 'a9']]]);

    $this->actingAs(seatUser($match, Side::South))
        ->postJson(route('matches.moves.store', $match), ['type' => 'pawn', 'to' => 'e9', 'version' => 1]);

    Event::assertDispatched(MatchUpdated::class, fn (MatchUpdated $e) => $e->broadcastWith()['status'] === 'finished');
    Event::assertDispatched(LobbyUpdated::class);
});

test('creating, joining and starting a match update the lobby', function () {
    Event::fake([MatchUpdated::class, LobbyUpdated::class]);
    $game = Game::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('games.matches.store', $game), ['mode' => 'online', 'player_count' => 2]);
    Event::assertDispatchedTimes(LobbyUpdated::class, 1);

    $this->actingAs(User::factory()->create())->post(route('matches.join', GameMatch::sole()));
    Event::assertDispatchedTimes(LobbyUpdated::class, 2);
    Event::assertDispatched(LobbyUpdated::class, fn (LobbyUpdated $e) => $e->broadcastOn() == [new PrivateChannel('lobby')]
        && $e->broadcastWith() === ['game' => $game->slug]);
});

test('abandoning broadcasts to the match and the lobby', function () {
    Event::fake([MatchUpdated::class, LobbyUpdated::class]);
    $match = GameMatch::factory()->inProgress(2, MatchMode::PassAndPlay)->create();

    $this->actingAs(User::find($match->created_by))->post(route('matches.abandon', $match));

    Event::assertDispatched(MatchUpdated::class, fn (MatchUpdated $e) => $e->broadcastWith()['end_reason'] === 'abandoned');
    Event::assertDispatched(LobbyUpdated::class);
});

test('auto-ending idle matches broadcasts to the match and the lobby', function () {
    Event::fake([MatchUpdated::class, LobbyUpdated::class]);
    $match = GameMatch::factory()->inProgress(2)->create();
    GameMatch::query()->whereKey($match->id)->update(['updated_at' => now()->subHours(2)]);

    $this->artisan('matches:end-inactive');

    Event::assertDispatched(MatchUpdated::class, fn (MatchUpdated $e) => $e->broadcastWith()['end_reason'] === 'inactive');
    Event::assertDispatched(LobbyUpdated::class);
});

// ----------------------------------------------------------------------- resilience

test('a move still succeeds when the websocket server is down', function () {
    // Real broadcaster pointed at a closed port: the broadcast fails, the move must not.
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.options.host' => '127.0.0.1',
        'broadcasting.connections.reverb.options.port' => 1,
        'broadcasting.connections.reverb.options.scheme' => 'http',
        'broadcasting.connections.reverb.key' => 'k',
        'broadcasting.connections.reverb.secret' => 's',
        'broadcasting.connections.reverb.app_id' => '1',
    ]);
    $match = GameMatch::factory()->inProgress(2)->create();

    $this->actingAs(seatUser($match, Side::South))
        ->postJson(route('matches.moves.store', $match), ['type' => 'pawn', 'to' => 'e2', 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.version', 2);

    expect($match->refresh()->version)->toBe(2);
});

// ----------------------------------------------------------------------- channel authorisation

function authorizeChannel(?User $user, string $channel)
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'k',
        'broadcasting.connections.reverb.secret' => 's',
        'broadcasting.connections.reverb.app_id' => '1',
    ]);
    // Channels were registered at boot on the test's "null" broadcaster; register them on reverb.
    Broadcast::purge();
    require base_path('routes/channels.php');

    if ($user) {
        test()->actingAs($user);
    }

    return test()->postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel]);
}

test('any logged-in user may follow a match and the lobby', function () {
    $match = GameMatch::factory()->inProgress(2)->create();
    $spectator = User::factory()->create();

    authorizeChannel($spectator, "private-match.{$match->id}")->assertOk()->assertJsonStructure(['auth']);
    authorizeChannel($spectator, 'private-lobby')->assertOk();
});

test('guests may not subscribe', function () {
    $match = GameMatch::factory()->inProgress(2)->create();

    authorizeChannel(null, "private-match.{$match->id}")->assertForbidden();
});

test('unknown matches cannot be subscribed to', function () {
    authorizeChannel(User::factory()->create(), 'private-match.999999')->assertForbidden();
});

<?php

namespace App\Broadcasting;

use App\Domain\Game\ApplyResult;
use App\Events\LobbyUpdated;
use App\Events\MatchUpdated;
use App\Http\Resources\MatchResource;
use App\Models\GameMatch;
use Illuminate\Support\Facades\DB;

/**
 * Tells connected clients that a match changed.
 *
 * - Runs after the surrounding transaction commits, so clients never see uncommitted state.
 * - Never throws: if Reverb is down the change is already saved; clients resync on reconnect.
 */
class MatchNotifier
{
    /** Board changed (move, abandon, auto-end). $lobby: also refresh lobby/waiting rooms. */
    public function matchChanged(GameMatch $match, bool $lobby = false, ?ApplyResult $result = null): void
    {
        DB::afterCommit(function () use ($match, $lobby, $result) {
            $match->loadMissing('players.user');
            $resource = new MatchResource($match);
            if ($result !== null) {
                $resource->withResult($result);
            }

            // JSON round-trip: enums/dates become exactly what clients receive.
            $payload = json_decode((string) json_encode($resource->resolve()), true);

            $this->send(new MatchUpdated($match->id, is_array($payload) ? $payload : []));

            if ($lobby) {
                $this->lobbyChanged($match);
            }
        });
    }

    /** Only what the lobby / waiting room shows changed (match opened, seat taken, started). */
    public function lobbyChanged(GameMatch $match): void
    {
        DB::afterCommit(function () use ($match) {
            $this->send(new LobbyUpdated((string) $match->game()->value('slug')));
        });
    }

    private function send(object $event): void
    {
        rescue(fn () => event($event), report: true);
    }
}

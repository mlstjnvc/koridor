<?php

namespace App\Actions\Matches;

use App\Broadcasting\MatchNotifier;
use App\Domain\Game\Engine;
use App\Enums\MatchStatus;
use App\Enums\MoveType;
use App\Models\GameMatch;
use App\Models\MatchMove;
use App\Services\TurnClock;
use Illuminate\Support\Facades\DB;

/**
 * Outcomes of an extension vote (docs/GAMEPLAY.md §7):
 *  - grant():   everyone approved, or the window closed (silence = approve) → untimed turn;
 *  - decline(): any decline → the timed-out player's turn passes to the next player.
 */
class ResolveExtensionVote
{
    public function __construct(
        private readonly MatchNotifier $notifier,
        private readonly TurnClock $clock,
    ) {}

    /** Close-job entry point: grants the extension if turn $turn's window has closed. Stale calls do nothing. */
    public function __invoke(int $matchId, int $turn): bool
    {
        return DB::transaction(function () use ($matchId, $turn) {
            $match = GameMatch::query()->lockForUpdate()->find($matchId);

            if ($match === null || ($match->state['turn'] ?? null) !== $turn || ! $this->isClosed($match)) {
                return false;
            }

            $this->grant($match);

            return true;
        });
    }

    public function isClosed(GameMatch $match): bool
    {
        return $match->status === MatchStatus::AwaitingExtension
            && $match->vote_deadline_at !== null
            && $match->vote_deadline_at->lte(now());
    }

    /** Untimed turn for the same player. $match must be locked. Saves and broadcasts. */
    public function grant(GameMatch $match): void
    {
        $match->status = MatchStatus::ExtendedTurn;
        $match->vote_deadline_at = null;
        $this->clock->stop($match);
        $match->version++;
        $match->save();

        $this->notifier->matchChanged($match);
    }

    /** Passes the timed-out player's turn. $match must be locked. Saves and broadcasts. */
    public function decline(GameMatch $match): void
    {
        $state = $match->gameState();
        $result = Engine::passTurn($state);

        $match->moves()->create([
            'turn' => $state->turn,
            'side' => $state->current,
            'type' => MoveType::Pass,
            'reason' => MatchMove::REASON_EXTENSION_DECLINED,
        ]);
        foreach ($result->passed as $i => $side) {
            $match->moves()->create([
                'turn' => $state->turn + 1 + $i,
                'side' => $side,
                'type' => MoveType::Pass,
                'reason' => MatchMove::REASON_NO_LEGAL_ACTION,
            ]);
        }

        $match->fillFromState($result->state);
        $match->status = MatchStatus::Playing;
        $match->vote_deadline_at = null;
        $match->version++;
        $this->clock->start($match);
        $match->save();

        $this->notifier->matchChanged($match, result: $result);
    }
}

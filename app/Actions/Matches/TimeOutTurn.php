<?php

namespace App\Actions\Matches;

use App\Broadcasting\MatchNotifier;
use App\Enums\MatchStatus;
use App\Jobs\CloseExtensionVote;
use App\Models\GameMatch;
use Illuminate\Support\Facades\DB;

/**
 * The player on turn ran out of time: the match pauses (nobody's turn is skipped)
 * and the other players get config('game.extension_vote_seconds') to vote on an
 * untimed extension (T11b).
 */
class TimeOutTurn
{
    public function __construct(private readonly MatchNotifier $notifier) {}

    /**
     * Pauses the match if turn $turn is still running and its deadline has passed.
     * Safe to call late, early or twice: anything stale is ignored.
     */
    public function __invoke(int $matchId, int $turn): bool
    {
        return DB::transaction(function () use ($matchId, $turn) {
            $match = GameMatch::query()->lockForUpdate()->find($matchId);

            if ($match === null || ($match->state['turn'] ?? null) !== $turn || ! $this->isOverdue($match)) {
                return false;
            }

            $this->pause($match);

            return true;
        });
    }

    public function isOverdue(GameMatch $match): bool
    {
        return $match->status === MatchStatus::Playing
            && $match->turn_deadline_at !== null
            && $match->turn_deadline_at->lte(now());
    }

    /** Pauses an already-locked, overdue match and saves it. */
    public function pause(GameMatch $match): void
    {
        $match->status = MatchStatus::AwaitingExtension;
        $match->turn_deadline_at = null;
        $match->vote_deadline_at = now()->addSeconds((int) config('game.extension_vote_seconds'));
        $match->version++;
        $match->save();

        CloseExtensionVote::dispatch($match->id, (int) ($match->state['turn'] ?? 0))
            ->delay($match->vote_deadline_at)
            ->afterCommit();
        $this->notifier->matchChanged($match);
    }
}

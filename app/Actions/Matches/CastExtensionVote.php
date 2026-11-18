<?php

namespace App\Actions\Matches;

use App\Broadcasting\MatchNotifier;
use App\Enums\MatchStatus;
use App\Enums\VoteDecision;
use App\Exceptions\MoveRejected;
use App\Models\GameMatch;
use App\Models\MatchPlayer;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Records one player's vote on the timed-out player's extension and resolves the vote when decided. */
class CastExtensionVote
{
    public function __construct(
        private readonly ResolveExtensionVote $resolve,
        private readonly MatchNotifier $notifier,
    ) {}

    /** @throws MoveRejected */
    public function __invoke(GameMatch $match, User $user, VoteDecision $decision): GameMatch
    {
        try {
            $outcome = DB::transaction(fn () => $this->cast($match, $user, $decision));
        } catch (UniqueConstraintViolationException) {
            throw MoveRejected::alreadyVoted(); // a double tap that slipped past the check
        }

        if ($outcome === 'closed') {
            // The window had already closed: the silence rule was applied (committed) instead.
            throw MoveRejected::voteClosed();
        }

        return $outcome;
    }

    /** @return GameMatch|'closed' */
    private function cast(GameMatch $match, User $user, VoteDecision $decision): GameMatch|string
    {
        /** @var GameMatch $locked */
        $locked = GameMatch::query()->with('players')->lockForUpdate()->findOrFail($match->id);

        if ($locked->status !== MatchStatus::AwaitingExtension) {
            throw MoveRejected::noVoteOpen();
        }

        $voterSides = $locked->voterSides();
        $seat = $locked->players->first(
            fn (MatchPlayer $p) => $p->user_id === $user->id && in_array($p->side, $voterSides, true),
        );
        if ($seat === null) {
            throw MoveRejected::notAVoter();
        }

        if ($this->resolve->isClosed($locked)) {
            $this->resolve->grant($locked);

            return 'closed';
        }

        $turn = $locked->gameState()->turn;
        if ($locked->votes()->where('turn', $turn)->where('side', $seat->side)->exists()) {
            throw MoveRejected::alreadyVoted();
        }

        $locked->votes()->create(['turn' => $turn, 'side' => $seat->side, 'user_id' => $user->id, 'decision' => $decision]);

        if ($decision === VoteDecision::Decline) {
            $this->resolve->decline($locked);

            return $locked;
        }

        $approvals = $locked->votes()->where('turn', $turn)->where('decision', VoteDecision::Approve)->count();
        if ($approvals === count($voterSides)) {
            $this->resolve->grant($locked);

            return $locked;
        }

        // Still waiting for others: publish the progress.
        $locked->version++;
        $locked->save();
        $this->notifier->matchChanged($locked);

        return $locked;
    }
}

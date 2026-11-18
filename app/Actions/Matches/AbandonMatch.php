<?php

namespace App\Actions\Matches;

use App\Broadcasting\MatchNotifier;
use App\Enums\EndReason;
use App\Enums\MatchStatus;
use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Ends an unfinished match without a winner. Only its creator may do this. */
class AbandonMatch
{
    public function __construct(private readonly MatchNotifier $notifier) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function __invoke(GameMatch $match, User $user): GameMatch
    {
        if (! $match->isCreator($user)) {
            throw new AuthorizationException('Only the player who created the match can end it.');
        }

        return DB::transaction(function () use ($match) {
            /** @var GameMatch $locked */
            $locked = GameMatch::query()->lockForUpdate()->findOrFail($match->id);

            if ($locked->status === MatchStatus::Finished) {
                throw ValidationException::withMessages(['match' => 'This match is already over.']);
            }

            $locked->finish(EndReason::Abandoned);
            $locked->save();
            $this->notifier->matchChanged($locked, lobby: true);

            return $locked;
        });
    }
}

<?php

namespace App\Actions\Matches;

use App\Broadcasting\MatchNotifier;
use App\Domain\Game\GameState;
use App\Enums\MatchMode;
use App\Enums\MatchStatus;
use App\Models\GameMatch;
use App\Models\MatchPlayer;
use App\Models\User;
use App\Services\TurnClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Seats a user in an online match's waiting room (next free side in turn order)
 * and starts the match when the last seat is filled.
 */
class JoinMatch
{
    public function __construct(
        private readonly MatchNotifier $notifier,
        private readonly TurnClock $clock,
    ) {}

    /** @throws ValidationException */
    public function __invoke(GameMatch $match, User $user): GameMatch
    {
        try {
            return DB::transaction(function () use ($match, $user) {
                /** @var GameMatch $locked */
                $locked = GameMatch::query()->with('players')->lockForUpdate()->findOrFail($match->id);

                if ($locked->mode !== MatchMode::Online || $locked->status !== MatchStatus::Waiting) {
                    throw self::refuse('This match is not open for joining.');
                }
                if ($locked->isPlayer($user)) {
                    throw self::refuse('You already have a seat in this match.');
                }

                $taken = $locked->players->map(fn (MatchPlayer $p) => $p->side)->all();
                $free = array_values(array_filter(
                    GameState::start($locked->player_count)->players,
                    fn ($side) => ! in_array($side, $taken, true),
                ));
                if ($free === []) {
                    throw self::refuse('This match is full.');
                }

                $locked->players()->create(['user_id' => $user->id, 'side' => $free[0]]);

                if (count($free) === 1) {
                    $locked->begin();
                    $this->clock->start($locked);
                } else {
                    $locked->version++; // waiting-room change; also counts as activity
                }
                $locked->save();
                $this->notifier->lobbyChanged($locked);

                return $locked;
            });
        } catch (UniqueConstraintViolationException) {
            throw self::refuse('That seat was just taken. Please try again.');
        }
    }

    private static function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['match' => $message]);
    }
}

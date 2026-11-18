<?php

namespace App\Actions\Matches;

use App\Broadcasting\MatchNotifier;
use App\Domain\Game\GameState;
use App\Domain\Game\Side;
use App\Enums\MatchMode;
use App\Enums\MatchStatus;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens a new match in a game. A game holds at most one unfinished match
 * (enforced by the open_game_id unique index).
 */
class StartMatch
{
    public function __construct(private readonly MatchNotifier $notifier) {}

    /** @throws ValidationException when the game already has an open match */
    public function __invoke(Game $game, User $user, MatchMode $mode, int $playerCount): GameMatch
    {
        if ($game->openMatch()->exists()) {
            throw self::alreadyOpen();
        }

        try {
            return DB::transaction(function () use ($game, $user, $mode, $playerCount) {
                $match = $this->create($game, $user, $mode, $playerCount);
                $this->notifier->lobbyChanged($match);

                return $match;
            });
        } catch (UniqueConstraintViolationException) {
            throw self::alreadyOpen(); // lost a race with another start
        }
    }

    private function create(Game $game, User $user, MatchMode $mode, int $playerCount): GameMatch
    {
        $match = new GameMatch([
            'created_by' => $user->id,
            'mode' => $mode,
            'status' => MatchStatus::Waiting,
            'player_count' => $playerCount,
            'version' => 0,
        ]);
        $game->matches()->save($match);

        if ($mode === MatchMode::Online) {
            // Waiting room: the creator sits South; others join until every seat is taken.
            $match->players()->create(['user_id' => $user->id, 'side' => Side::South]);

            return $match;
        }

        // Pass-and-play: one user on every side, starts immediately, no timer.
        foreach (GameState::start($playerCount)->players as $side) {
            $match->players()->create(['user_id' => $user->id, 'side' => $side]);
        }
        $match->begin();
        $match->save();

        return $match;
    }

    private static function alreadyOpen(): ValidationException
    {
        return ValidationException::withMessages(['match' => 'A match is already open in this game.']);
    }
}

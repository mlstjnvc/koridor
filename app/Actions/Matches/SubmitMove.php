<?php

namespace App\Actions\Matches;

use App\Broadcasting\MatchNotifier;
use App\Domain\Game\Action;
use App\Domain\Game\ApplyResult;
use App\Domain\Game\Engine;
use App\Domain\Game\GameStatus;
use App\Domain\Game\IllegalAction;
use App\Domain\Game\MovePawn;
use App\Domain\Game\PlaceWall;
use App\Domain\Game\Side;
use App\Enums\EndReason;
use App\Enums\MatchStatus;
use App\Enums\MoveType;
use App\Exceptions\MoveRejected;
use App\Models\GameMatch;
use App\Models\MatchMove;
use App\Models\User;
use App\Services\TurnClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Validates and applies one player action.
 *
 * Concurrency: the match row is locked (SELECT … FOR UPDATE) for the whole transaction,
 * so concurrent submits are serialised; the client's expected version then rejects
 * anything based on an outdated board (double taps, two tabs, late requests).
 */
class SubmitMove
{
    public function __construct(
        private readonly MatchNotifier $notifier,
        private readonly TurnClock $clock,
        private readonly TimeOutTurn $timeOut,
    ) {}

    /**
     * @return array{match: GameMatch, result: ApplyResult}
     *
     * @throws MoveRejected
     */
    public function __invoke(GameMatch $match, User $user, Action $action, int $expectedVersion): array
    {
        if (! $match->isPlayer($user)) {
            throw MoveRejected::notAPlayer();
        }

        try {
            $outcome = $this->apply($match, $user, $action, $expectedVersion);
        } catch (UniqueConstraintViolationException) {
            // Backstop: the (match, turn) index caught a write the lock should have serialised.
            throw MoveRejected::versionConflict($match->fresh()->version ?? $expectedVersion);
        }

        if ($outcome === null) {
            // The deadline passed before this move arrived; the match is now paused (committed).
            throw MoveRejected::turnTimedOut();
        }

        return $outcome;
    }

    /** @return array{match: GameMatch, result: ApplyResult}|null null when the turn had already timed out */
    private function apply(GameMatch $match, User $user, Action $action, int $expectedVersion): ?array
    {
        return DB::transaction(function () use ($match, $user, $action, $expectedVersion) {
            /** @var GameMatch $locked */
            $locked = GameMatch::query()->with('players')->lockForUpdate()->findOrFail($match->id);

            if ($locked->version !== $expectedVersion) {
                throw MoveRejected::versionConflict($locked->version);
            }

            if ($this->timeOut->isOverdue($locked)) {
                $this->timeOut->pause($locked); // committed with this transaction

                return null;
            }

            if (! $locked->status->acceptsMoves()) {
                throw MoveRejected::notAccepting(match ($locked->status) {
                    MatchStatus::Waiting => 'match_not_started',
                    MatchStatus::AwaitingExtension => 'awaiting_extension',
                    default => 'game_over',
                });
            }

            $state = $locked->gameState();
            if (! $locked->controls($user, $state->current)) {
                throw MoveRejected::notYourTurn();
            }

            try {
                $result = Engine::apply($state, $state->current, $action);
            } catch (IllegalAction $e) {
                throw MoveRejected::fromEngine($e->error);
            }

            $this->log($locked, $user, $state->current, $state->turn, $action, $result);
            $this->persist($locked, $result);
            $this->notifier->matchChanged($locked, lobby: $locked->status === MatchStatus::Finished, result: $result);

            return ['match' => $locked, 'result' => $result];
        });
    }

    private function persist(GameMatch $match, ApplyResult $result): void
    {
        $match->fillFromState($result->state);

        if ($result->state->status === GameStatus::Finished) {
            $match->finish(EndReason::Won);
            $this->clock->stop($match);
        } else {
            $match->version++;
            // An extended (untimed) turn ends with the move; the next turn is normal again.
            $match->status = MatchStatus::Playing;
            $this->clock->start($match);
        }

        $match->save();
    }

    private function log(GameMatch $match, User $user, Side $side, int $turn, Action $action, ApplyResult $result): void
    {
        [$type, $notation] = match (true) {
            $action instanceof MovePawn => [MoveType::Pawn, $action->to->notation()],
            $action instanceof PlaceWall => [MoveType::Wall, $action->wall->notation()],
            default => throw new LogicException('Unknown action '.$action::class),
        };

        $entries = [[
            'turn' => $turn,
            'side' => $side,
            'type' => $type,
            'notation' => $notation,
            'user_id' => $user->id,
        ]];

        foreach ($result->passed as $i => $passedSide) {
            $entries[] = [
                'turn' => $turn + 1 + $i,
                'side' => $passedSide,
                'type' => MoveType::Pass,
                'reason' => MatchMove::REASON_NO_LEGAL_ACTION,
            ];
        }

        foreach ($entries as $entry) {
            $match->moves()->create($entry);
        }
    }
}

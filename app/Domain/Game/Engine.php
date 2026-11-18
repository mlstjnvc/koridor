<?php

declare(strict_types=1);

namespace App\Domain\Game;

use LogicException;

/**
 * Turn rules (docs/GAMEPLAY.md §3, §4.4, §6). Stateless: every call takes a state and
 * returns a new one. The only entry points that change a match are apply() and passTurn().
 */
final class Engine
{
    /** @throws IllegalAction */
    public static function apply(GameState $state, Side $side, Action $action): ApplyResult
    {
        if ($state->status === GameStatus::Finished) {
            throw new IllegalAction(ActionError::GameOver);
        }
        if ($side !== $state->current) {
            throw new IllegalAction(ActionError::NotYourTurn);
        }

        return match (true) {
            $action instanceof MovePawn => self::movePawn($state, $side, $action->to),
            $action instanceof PlaceWall => self::placeWall($state, $side, $action->wall),
            default => throw new LogicException('Unknown action '.$action::class),
        };
    }

    /**
     * Ends the current player's turn without an action. Used when an extension vote
     * is declined (the timed-out player loses this turn only).
     *
     * @throws IllegalAction
     */
    public static function passTurn(GameState $state): ApplyResult
    {
        if ($state->status === GameStatus::Finished) {
            throw new IllegalAction(ActionError::GameOver);
        }

        return self::advance($state);
    }

    /** @return list<Position> squares the current player's pawn may move to (empty once finished) */
    public static function legalPawnTargets(GameState $state): array
    {
        if ($state->status === GameStatus::Finished) {
            return [];
        }

        return PawnMoves::legalTargets($state->board, $state->current, $state->pawns);
    }

    /** @return list<Wall> walls the current player may place (empty once finished or out of walls) */
    public static function legalWalls(GameState $state): array
    {
        if ($state->status === GameStatus::Finished || $state->wallsLeft[$state->current->value] === 0) {
            return [];
        }

        return WallValidator::legalWalls($state->board, $state->pawns);
    }

    private static function movePawn(GameState $state, Side $side, Position $to): ApplyResult
    {
        if (! PawnMoves::isLegal($state->board, $side, $state->pawns, $to)) {
            throw new IllegalAction(ActionError::IllegalPawnMove);
        }

        $moved = $state->with(pawns: [...$state->pawns, $side->value => $to]);

        if ($side->isGoal($to)) {
            return new ApplyResult($moved->with(status: GameStatus::Finished, winner: $side));
        }

        return self::advance($moved);
    }

    private static function placeWall(GameState $state, Side $side, Wall $wall): ApplyResult
    {
        if ($state->wallsLeft[$side->value] === 0) {
            throw new IllegalAction(ActionError::NoWallsLeft);
        }

        $error = WallValidator::validate($state->board, $wall, $state->pawns);
        if ($error !== null) {
            throw new IllegalAction(ActionError::fromWallError($error));
        }

        return self::advance($state->with(
            board: $state->board->withWall($wall),
            wallsLeft: [...$state->wallsLeft, $side->value => $state->wallsLeft[$side->value] - 1],
        ));
    }

    /**
     * Hands the turn to the next seated player, automatically passing anyone with no
     * legal action (§4.4).
     *
     * Not everyone can be stuck at once: the path rule guarantees every pawn a wall-free
     * route to its goal, so the pawn at the front of a blocked group can always step
     * along its route. The loop is bounded anyway.
     */
    private static function advance(GameState $state): ApplyResult
    {
        $passed = [];
        $next = $state->with(current: $state->nextAfter($state->current), turn: $state->turn + 1);

        foreach ($state->players as $_) {
            if (self::hasAnyAction($next)) {
                return new ApplyResult($next, $passed);
            }
            $passed[] = $next->current;
            $next = $next->with(current: $next->nextAfter($next->current), turn: $next->turn + 1);
        }

        throw new LogicException('No seated player has a legal action.'); // @codeCoverageIgnore
    }

    private static function hasAnyAction(GameState $state): bool
    {
        return self::legalPawnTargets($state) !== [] || self::legalWalls($state) !== [];
    }
}

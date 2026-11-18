<?php

declare(strict_types=1);

namespace App\Domain\Game;

use InvalidArgumentException;

/**
 * Pawn movement rules (docs/GAMEPLAY.md §4).
 *
 * For each of the four directions:
 *   1. Board edge or wall in the way → nothing.
 *   2. Neighbouring square free → step there.
 *   3. Neighbouring square holds a pawn →
 *        a. square behind it reachable and free → straight jump (and nothing else);
 *        b. otherwise (wall, board edge or another pawn behind) → diagonal sidestep to
 *           either side of the jumped pawn, each only if not walled off, on the board and free.
 *   Pawns are never jumped two at a time.
 */
final class PawnMoves
{
    /**
     * Every square the pawn of $side may move to this turn.
     *
     * @param  array<string, Position>  $pawns  all pawn positions keyed by Side value
     * @return list<Position>
     */
    public static function legalTargets(Board $board, Side $side, array $pawns): array
    {
        $from = $pawns[$side->value]
            ?? throw new InvalidArgumentException("No {$side->value} pawn on the board.");

        $occupied = [];
        foreach ($pawns as $position) {
            $occupied[$position->key()] = true;
        }
        $isFree = fn (Position $p): bool => ! isset($occupied[$p->key()]);

        $targets = [];
        foreach (Direction::cases() as $direction) {
            if ($board->isBlocked($from, $direction)) {
                continue;
            }

            /** @var Position $adjacent not null: isBlocked() covers the board edge */
            $adjacent = $from->step($direction);

            if ($isFree($adjacent)) {
                $targets[] = $adjacent;

                continue;
            }

            $behind = $board->isBlocked($adjacent, $direction) ? null : $adjacent->step($direction);
            if ($behind !== null && $isFree($behind)) {
                $targets[] = $behind;

                continue;
            }

            foreach ($direction->perpendicular() as $sideways) {
                if ($board->isBlocked($adjacent, $sideways)) {
                    continue;
                }
                /** @var Position $diagonal */
                $diagonal = $adjacent->step($sideways);
                if ($isFree($diagonal)) {
                    $targets[] = $diagonal;
                }
            }
        }

        return $targets;
    }

    /** @param array<string, Position> $pawns */
    public static function isLegal(Board $board, Side $side, array $pawns, Position $to): bool
    {
        foreach (self::legalTargets($board, $side, $pawns) as $target) {
            if ($target->equals($to)) {
                return true;
            }
        }

        return false;
    }
}

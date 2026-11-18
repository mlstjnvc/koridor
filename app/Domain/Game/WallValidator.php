<?php

declare(strict_types=1);

namespace App\Domain\Game;

/**
 * Wall legality: geometry (bounds, overlap, crossing) and the path rule
 * (every pawn must keep at least one route to its goal).
 *
 * Whether the player still has walls left is a turn rule, checked by the engine.
 */
final class WallValidator
{
    /**
     * @param  array<string, Position>  $pawns  pawn positions keyed by Side value
     */
    public static function validate(Board $board, Wall $wall, array $pawns): ?WallPlacementError
    {
        return self::geometryError($board, $wall) ?? self::pathError($board->withWall($wall), $pawns);
    }

    /**
     * Every wall that may legally be placed right now.
     *
     * @param  array<string, Position>  $pawns
     * @return list<Wall>
     */
    public static function legalWalls(Board $board, array $pawns): array
    {
        return array_values(array_filter(
            Wall::all(),
            fn (Wall $wall) => self::validate($board, $wall, $pawns) === null,
        ));
    }

    private static function geometryError(Board $board, Wall $wall): ?WallPlacementError
    {
        if (! $wall->isWithinBoard()) {
            return WallPlacementError::OutOfBounds;
        }

        $conflicts = $wall->conflicts();
        foreach ($conflicts['same'] as $other) {
            if ($board->hasWall($other)) {
                return WallPlacementError::Overlap;
            }
        }

        return $board->hasWall($conflicts['crossing']) ? WallPlacementError::Crosses : null;
    }

    /** @param array<string, Position> $pawns */
    private static function pathError(Board $board, array $pawns): ?WallPlacementError
    {
        $finder = new PathFinder;
        foreach ($pawns as $side => $position) {
            if (! $finder->hasPath($board, $position, Side::from($side))) {
                return WallPlacementError::BlocksPath;
            }
        }

        return null;
    }
}

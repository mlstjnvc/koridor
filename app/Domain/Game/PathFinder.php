<?php

declare(strict_types=1);

namespace App\Domain\Game;

/**
 * Breadth-first search over the 81 squares. Only walls and the board edge block;
 * other pawns are ignored because they move and walls do not.
 */
final class PathFinder
{
    public function hasPath(Board $board, Position $from, Side $side): bool
    {
        return $this->distanceToGoal($board, $from, $side) !== null;
    }

    /** Fewest steps from $from to any goal square of $side, or null if unreachable. */
    public function distanceToGoal(Board $board, Position $from, Side $side): ?int
    {
        $goal = self::goalKeys($side);
        $start = $from->key();

        if (isset($goal[$start])) {
            return 0;
        }

        $frontier = [$start];
        $seen = [$start => true];

        for ($distance = 1; $frontier !== []; $distance++) {
            $next = [];
            foreach ($frontier as $key) {
                foreach ($board->openNeighbours($key) as $neighbour) {
                    if (isset($seen[$neighbour])) {
                        continue;
                    }
                    if (isset($goal[$neighbour])) {
                        return $distance;
                    }
                    $seen[$neighbour] = true;
                    $next[] = $neighbour;
                }
            }
            $frontier = $next;
        }

        return null;
    }

    /** @return array<int, true> square keys on $side's goal edge */
    private static function goalKeys(Side $side): array
    {
        static $cache = [];

        if (! isset($cache[$side->value])) {
            $keys = [];
            for ($col = 0; $col < Position::SIZE; $col++) {
                for ($row = 0; $row < Position::SIZE; $row++) {
                    $p = new Position($col, $row);
                    if ($side->isGoal($p)) {
                        $keys[$p->key()] = true;
                    }
                }
            }
            $cache[$side->value] = $keys;
        }

        return $cache[$side->value];
    }
}

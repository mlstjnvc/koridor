<?php

declare(strict_types=1);

namespace App\Domain\Game;

/**
 * A seat at the table. Case order is the clockwise turn order (South moves first).
 */
enum Side: string
{
    case South = 'south';
    case West = 'west';
    case North = 'north';
    case East = 'east';

    public function start(): Position
    {
        return match ($this) {
            self::South => new Position(4, 0),
            self::West => new Position(0, 4),
            self::North => new Position(4, 8),
            self::East => new Position(8, 4),
        };
    }

    public function isGoal(Position $p): bool
    {
        $last = Position::SIZE - 1;

        return match ($this) {
            self::South => $p->row === $last,
            self::North => $p->row === 0,
            self::West => $p->col === $last,
            self::East => $p->col === 0,
        };
    }
}

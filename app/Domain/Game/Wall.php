<?php

declare(strict_types=1);

namespace App\Domain\Game;

use InvalidArgumentException;

/**
 * A two-square wall, identified by its anchor square + orientation.
 *
 * The anchor is the lower-left square of the 2×2 block whose centre the wall passes through:
 *   Horizontal at (c, r): blocks movement between rows r and r+1 in columns c and c+1.
 *   Vertical   at (c, r): blocks movement between columns c and c+1 in rows r and r+1.
 *
 * Any square can be named as an anchor so that user input parses; anchors in column i
 * or row 9 stick out past the board and are reported by {@see isWithinBoard()}.
 */
final readonly class Wall
{
    /** Number of groove intersections along one side (anchors a–h × 1–8). */
    public const SPAN = Position::SIZE - 1;

    public function __construct(public int $col, public int $row, public Orientation $orientation)
    {
        if (! Position::inBounds($col, $row)) {
            throw new InvalidArgumentException("Wall anchor ({$col},{$row}) is off the board.");
        }
    }

    public static function fromNotation(string $notation): self
    {
        if (! preg_match('/^([a-i][1-9])([hv])$/', $notation, $m)) {
            throw new InvalidArgumentException("Invalid wall \"{$notation}\".");
        }

        $anchor = Position::fromNotation($m[1]);

        return new self($anchor->col, $anchor->row, Orientation::from($m[2]));
    }

    /** @return list<self> every placement that fits on the board (8 × 8 × 2 = 128) */
    public static function all(): array
    {
        $walls = [];
        foreach (Orientation::cases() as $orientation) {
            for ($row = 0; $row < self::SPAN; $row++) {
                for ($col = 0; $col < self::SPAN; $col++) {
                    $walls[] = new self($col, $row, $orientation);
                }
            }
        }

        return $walls;
    }

    public function isWithinBoard(): bool
    {
        return $this->col < self::SPAN && $this->row < self::SPAN;
    }

    public function notation(): string
    {
        return (new Position($this->col, $this->row))->notation().$this->orientation->value;
    }

    public function key(): string
    {
        return $this->notation();
    }

    /**
     * Walls that cannot coexist with this one: itself, the two same-orientation
     * walls shifted by one square along its length, and the perpendicular wall
     * through the same midpoint. Some may be off the board; callers only look them up.
     *
     * @return array{same: list<self>, crossing: self}
     */
    public function conflicts(): array
    {
        $along = $this->orientation === Orientation::Horizontal ? [1, 0] : [0, 1];
        $same = [$this];
        foreach ([-1, 1] as $sign) {
            $col = $this->col + $sign * $along[0];
            $row = $this->row + $sign * $along[1];
            if (Position::inBounds($col, $row)) {
                $same[] = new self($col, $row, $this->orientation);
            }
        }

        $other = $this->orientation === Orientation::Horizontal ? Orientation::Vertical : Orientation::Horizontal;

        return ['same' => $same, 'crossing' => new self($this->col, $this->row, $other)];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Game;

use InvalidArgumentException;

/**
 * A square on the 9×9 board. col 0–8 = a–i (left→right), row 0–8 = 1–9 (bottom→top).
 */
final readonly class Position
{
    public const SIZE = 9;

    public function __construct(public int $col, public int $row)
    {
        if (! self::inBounds($col, $row)) {
            throw new InvalidArgumentException("Square ({$col},{$row}) is off the board.");
        }
    }

    public static function inBounds(int $col, int $row): bool
    {
        return $col >= 0 && $col < self::SIZE && $row >= 0 && $row < self::SIZE;
    }

    public static function fromNotation(string $notation): self
    {
        if (! preg_match('/^([a-i])([1-9])$/', $notation, $m)) {
            throw new InvalidArgumentException("Invalid square \"{$notation}\".");
        }

        return new self(ord($m[1]) - ord('a'), (int) $m[2] - 1);
    }

    public function notation(): string
    {
        return chr(ord('a') + $this->col).($this->row + 1);
    }

    /** The neighbouring square in $direction, or null past the board edge. Ignores walls. */
    public function step(Direction $direction): ?self
    {
        $col = $this->col + $direction->dCol();
        $row = $this->row + $direction->dRow();

        return self::inBounds($col, $row) ? new self($col, $row) : null;
    }

    public function equals(self $other): bool
    {
        return $this->col === $other->col && $this->row === $other->row;
    }

    /** Compact integer key (0–80) for sets and visited maps. */
    public function key(): int
    {
        return $this->row * self::SIZE + $this->col;
    }
}

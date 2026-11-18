<?php

declare(strict_types=1);

namespace App\Domain\Game;

enum Direction: string
{
    case Up = 'up';
    case Down = 'down';
    case Left = 'left';
    case Right = 'right';

    /** Stable 0–3 index, used for compact edge keys. */
    public function index(): int
    {
        return match ($this) {
            self::Up => 0,
            self::Down => 1,
            self::Left => 2,
            self::Right => 3,
        };
    }

    public function dCol(): int
    {
        return match ($this) {
            self::Left => -1,
            self::Right => 1,
            default => 0,
        };
    }

    public function dRow(): int
    {
        return match ($this) {
            self::Down => -1,
            self::Up => 1,
            default => 0,
        };
    }

    public function opposite(): self
    {
        return match ($this) {
            self::Up => self::Down,
            self::Down => self::Up,
            self::Left => self::Right,
            self::Right => self::Left,
        };
    }

    /** @return array{0: self, 1: self} */
    public function perpendicular(): array
    {
        return match ($this) {
            self::Up, self::Down => [self::Left, self::Right],
            self::Left, self::Right => [self::Up, self::Down],
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Game;

use InvalidArgumentException;

/**
 * Immutable set of placed walls. Knows which moves between adjacent squares are blocked.
 * Pawns are not part of the board; they live in the game state.
 *
 * Besides the walls themselves, the board keeps a set of blocked directed edges
 * (square key × 4 + direction index) so movement and path checks are O(1) lookups.
 */
final readonly class Board
{
    /**
     * @param  array<string, Wall>  $walls  keyed by Wall::key(), in placement order
     * @param  array<int, true>  $blocked  directed edge keys blocked by walls
     */
    private function __construct(private array $walls, private array $blocked) {}

    public static function empty(): self
    {
        return new self([], []);
    }

    /** @param iterable<Wall> $walls */
    public static function withWalls(iterable $walls): self
    {
        $board = self::empty();
        foreach ($walls as $wall) {
            $board = $board->withWall($wall);
        }

        return $board;
    }

    /** Returns a new board with $wall added. Legality is the caller's job ({@see WallValidator}). */
    public function withWall(Wall $wall): self
    {
        if (! $wall->isWithinBoard()) {
            throw new InvalidArgumentException("Wall {$wall->notation()} does not fit on the board.");
        }

        $blocked = $this->blocked;
        foreach (self::edgesOf($wall) as $edge) {
            $blocked[$edge] = true;
        }

        return new self([...$this->walls, $wall->key() => $wall], $blocked);
    }

    public function hasWall(Wall $wall): bool
    {
        return isset($this->walls[$wall->key()]);
    }

    /** @return list<Wall> in placement order */
    public function walls(): array
    {
        return array_values($this->walls);
    }

    /** True if a pawn on $from cannot step one square in $direction (board edge or wall). */
    public function isBlocked(Position $from, Direction $direction): bool
    {
        return $from->step($direction) === null
            || isset($this->blocked[$from->key() * 4 + $direction->index()]);
    }

    /**
     * Neighbouring square keys reachable in one step from square key $key (walls and edges respected).
     * Hot path for path finding: works on ints only.
     *
     * @return list<int>
     */
    public function openNeighbours(int $key): array
    {
        $size = Position::SIZE;
        $col = $key % $size;
        $row = intdiv($key, $size);
        $base = $key * 4;
        $out = [];

        if ($row < $size - 1 && ! isset($this->blocked[$base])) {
            $out[] = $key + $size;
        }
        if ($row > 0 && ! isset($this->blocked[$base + 1])) {
            $out[] = $key - $size;
        }
        if ($col > 0 && ! isset($this->blocked[$base + 2])) {
            $out[] = $key - 1;
        }
        if ($col < $size - 1 && ! isset($this->blocked[$base + 3])) {
            $out[] = $key + 1;
        }

        return $out;
    }

    /**
     * The 8 directed edges a wall closes: 2 squares on each side, both directions.
     *
     * @return list<int>
     */
    private static function edgesOf(Wall $wall): array
    {
        [$c, $r] = [$wall->col, $wall->row];

        // [square, direction] pairs on one side; the mirror side is the neighbour stepping back.
        $pairs = $wall->orientation === Orientation::Horizontal
            ? [[$c, $r, Direction::Up], [$c + 1, $r, Direction::Up]]
            : [[$c, $r, Direction::Right], [$c, $r + 1, Direction::Right]];

        $edges = [];
        foreach ($pairs as [$col, $row, $direction]) {
            // In-board walls (anchors a–h × 1–8) always have a square on both sides.
            $from = new Position($col, $row);
            $to = new Position($col + $direction->dCol(), $row + $direction->dRow());
            $edges[] = $from->key() * 4 + $direction->index();
            $edges[] = $to->key() * 4 + $direction->opposite()->index();
        }

        return $edges;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Game;

use InvalidArgumentException;

/**
 * Complete, immutable snapshot of a match. Engine::apply() returns new instances.
 *
 * Serialises to a small JSON-friendly array (see toArray()) that is stored as-is.
 */
final readonly class GameState
{
    private const WALLS_PER_PLAYER = [2 => 10, 3 => 6, 4 => 5];

    /**
     * @param  list<Side>  $players  seated sides in turn order
     * @param  array<string, Position>  $pawns  keyed by Side value
     * @param  array<string, int>  $wallsLeft  keyed by Side value
     */
    public function __construct(
        public array $players,
        public array $pawns,
        public Board $board,
        public array $wallsLeft,
        public Side $current,
        public GameStatus $status,
        public ?Side $winner,
        public int $turn,
    ) {}

    public static function start(int $playerCount): self
    {
        $players = match ($playerCount) {
            2 => [Side::South, Side::North],
            3 => [Side::South, Side::West, Side::North],
            4 => Side::cases(),
            default => throw new InvalidArgumentException("Unsupported player count {$playerCount}; use 2, 3 or 4."),
        };

        $pawns = [];
        $wallsLeft = [];
        foreach ($players as $side) {
            $pawns[$side->value] = $side->start();
            $wallsLeft[$side->value] = self::WALLS_PER_PLAYER[$playerCount];
        }

        return new self($players, $pawns, Board::empty(), $wallsLeft, Side::South, GameStatus::Playing, null, 1);
    }

    /** The side that moves after $side (clockwise among seated players). */
    public function nextAfter(Side $side): Side
    {
        $index = array_search($side, $this->players, true);

        return $this->players[((int) $index + 1) % count($this->players)];
    }

    public function isSeated(Side $side): bool
    {
        return in_array($side, $this->players, true);
    }

    /**
     * @param  array<string, Position>|null  $pawns
     * @param  array<string, int>|null  $wallsLeft
     */
    public function with(
        ?array $pawns = null,
        ?Board $board = null,
        ?array $wallsLeft = null,
        ?Side $current = null,
        ?GameStatus $status = null,
        ?Side $winner = null,
        ?int $turn = null,
    ): self {
        return new self(
            $this->players,
            $pawns ?? $this->pawns,
            $board ?? $this->board,
            $wallsLeft ?? $this->wallsLeft,
            $current ?? $this->current,
            $status ?? $this->status,
            $winner ?? $this->winner,
            $turn ?? $this->turn,
        );
    }

    /**
     * @return array{
     *     players: list<string>, pawns: array<string, string>, walls: list<string>,
     *     walls_left: array<string, int>, current: string, status: string, winner: ?string, turn: int
     * }
     */
    public function toArray(): array
    {
        return [
            'players' => array_map(fn (Side $s) => $s->value, $this->players),
            'pawns' => array_map(fn (Position $p) => $p->notation(), $this->pawns),
            'walls' => array_map(fn (Wall $w) => $w->notation(), $this->board->walls()),
            'walls_left' => $this->wallsLeft,
            'current' => $this->current->value,
            'status' => $this->status->value,
            'winner' => $this->winner?->value,
            'turn' => $this->turn,
        ];
    }

    /**
     * Rebuilds a state from toArray() output. Validates structure, not game history.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $players = array_values(array_map(self::side(...), self::list($data, 'players')));
        if (! isset(self::WALLS_PER_PLAYER[count($players)]) || count(array_unique(array_map(fn (Side $s) => $s->value, $players))) !== count($players)) {
            throw new InvalidArgumentException('Invalid player list.');
        }

        $pawns = [];
        $wallsLeft = [];
        $storedPawns = self::list($data, 'pawns', assoc: true);
        $storedWalls = self::list($data, 'walls_left', assoc: true);
        foreach ($players as $side) {
            if (! is_string($storedPawns[$side->value] ?? null) || ! is_int($storedWalls[$side->value] ?? null)) {
                throw new InvalidArgumentException("Missing pawn or wall count for {$side->value}.");
            }
            $pawns[$side->value] = Position::fromNotation($storedPawns[$side->value]);
            $wallsLeft[$side->value] = $storedWalls[$side->value];
        }

        $board = Board::withWalls(array_map(
            fn (mixed $w) => Wall::fromNotation(is_string($w) ? $w : ''),
            self::list($data, 'walls'),
        ));

        $state = new self(
            $players,
            $pawns,
            $board,
            $wallsLeft,
            self::side($data['current'] ?? null),
            GameStatus::tryFrom(is_string($data['status'] ?? null) ? $data['status'] : '')
                ?? throw new InvalidArgumentException('Invalid status.'),
            ($data['winner'] ?? null) === null ? null : self::side($data['winner']),
            is_int($data['turn'] ?? null) ? $data['turn'] : throw new InvalidArgumentException('Invalid turn.'),
        );

        if (! $state->isSeated($state->current) || ($state->winner !== null && ! $state->isSeated($state->winner))) {
            throw new InvalidArgumentException('Current player or winner is not seated.');
        }

        return $state;
    }

    private static function side(mixed $value): Side
    {
        return Side::tryFrom(is_string($value) ? $value : '')
            ?? throw new InvalidArgumentException('Invalid side '.json_encode($value).'.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<array-key, mixed>
     */
    private static function list(array $data, string $key, bool $assoc = false): array
    {
        $value = $data[$key] ?? null;
        if (! is_array($value) || (! $assoc && ! array_is_list($value))) {
            throw new InvalidArgumentException("Invalid {$key}.");
        }

        return $value;
    }
}

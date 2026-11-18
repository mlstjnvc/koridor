<?php

declare(strict_types=1);

use App\Domain\Game\Board;
use App\Domain\Game\PawnMoves;
use App\Domain\Game\Position;
use App\Domain\Game\Side;
use App\Domain\Game\Wall;

/**
 * Scenarios follow docs/GAMEPLAY.md §4. Helper notation:
 *   moves('e5', ['north' => 'e6'], 'e6h')  → legal targets for the South pawn on e5,
 *   with North on e6 and a wall e6h, as a sorted list of squares.
 *
 * @param  array<string, string>  $others  other pawns, Side value => square
 * @return list<string>
 */
function moves(string $from, array $others = [], string ...$walls): array
{
    $pawns = ['south' => Position::fromNotation($from)];
    foreach ($others as $side => $square) {
        $pawns[$side] = Position::fromNotation($square);
    }

    $board = Board::withWalls(array_map(Wall::fromNotation(...), $walls));
    $targets = array_map(fn (Position $p) => $p->notation(), PawnMoves::legalTargets($board, Side::South, $pawns));
    sort($targets);

    return $targets;
}

// ----------------------------------------------------------------------- §4.1 normal steps

test('a lone pawn steps one square in each direction', function () {
    expect(moves('e5'))->toBe(['d5', 'e4', 'e6', 'f5']);
});

test('the board edge removes steps', function () {
    expect(moves('e1'))->toBe(['d1', 'e2', 'f1'])
        ->and(moves('a1'))->toBe(['a2', 'b1'])
        ->and(moves('i9'))->toBe(['h9', 'i8']);
});

test('walls block steps on both halves of their length', function () {
    expect(moves('e5', [], 'e5h'))->toBe(['d5', 'e4', 'f5'])        // wall above e5/f5
        ->and(moves('e5', [], 'd5h'))->toBe(['d5', 'e4', 'f5'])     // wall above d5/e5
        ->and(moves('e5', [], 'e5v'))->toBe(['d5', 'e4', 'e6'])     // wall right of e5/e6
        ->and(moves('e5', [], 'e4v'))->toBe(['d5', 'e4', 'e6'])     // wall right of e4/e5
        ->and(moves('e5', [], 'e4h', 'd5v'))->toBe(['e6', 'f5']);   // below and left
});

test('a pawn boxed in by walls has no moves', function () {
    // above (e5h), below (d4h), left (d5v), right (e4v) — a legal, non-crossing set
    expect(moves('e5', [], 'e5h', 'd4h', 'd5v', 'e4v'))->toBe([]);
});

// ----------------------------------------------------------------------- §4.2 straight jump

test('an adjacent pawn can be jumped straight over', function () {
    expect(moves('e5', ['north' => 'e6']))->toBe(['d5', 'e4', 'e7', 'f5']);
});

test('straight jumps work in every direction', function (string $other, string $landing) {
    expect(moves('e5', ['north' => $other]))->toContain($landing)->not->toContain($other);
})->with([
    'up' => ['e6', 'e7'],
    'down' => ['e4', 'e3'],
    'left' => ['d5', 'c5'],
    'right' => ['f5', 'g5'],
]);

test('no diagonal sidestep while the straight jump is open', function () {
    expect(moves('e5', ['north' => 'e6']))->not->toContain('d6')->not->toContain('f6');
});

test('a wall between the two pawns prevents the jump entirely', function () {
    // e5h sits between e5 and e6: no step, no jump, no sidestep
    expect(moves('e5', ['north' => 'e6'], 'e5h'))->toBe(['d5', 'e4', 'f5']);
});

test('a pawn can never be moved onto', function () {
    expect(moves('e5', ['north' => 'e6', 'west' => 'd5', 'east' => 'f5']))
        ->not->toContain('e6')->not->toContain('d5')->not->toContain('f5');
});

// ----------------------------------------------------------------------- §4.3 diagonal sidestep

test('a wall behind the jumped pawn allows both diagonal sidesteps', function () {
    // e6h is above e6: the straight jump to e7 is walled off
    expect(moves('e5', ['north' => 'e6'], 'e6h'))->toBe(['d5', 'd6', 'e4', 'f5', 'f6']);
});

test('the board edge behind the jumped pawn allows the sidesteps', function () {
    expect(moves('e8', ['north' => 'e9']))->toBe(['d8', 'd9', 'e7', 'f8', 'f9']);
});

test('a pawn behind the jumped pawn allows the sidesteps, never a double jump', function () {
    $targets = moves('e5', ['north' => 'e6', 'west' => 'e7']);

    expect($targets)->toBe(['d5', 'd6', 'e4', 'f5', 'f6'])
        ->not->toContain('e7')
        ->not->toContain('e8');
});

test('sidesteps work in every direction', function (string $other, string $wall, array $sides) {
    $targets = moves('e5', ['north' => $other], $wall);

    foreach ($sides as $side) {
        expect($targets)->toContain($side);
    }
})->with([
    'up, wall above e6' => ['e6', 'e6h', ['d6', 'f6']],
    'down, wall below e4' => ['e4', 'e3h', ['d4', 'f4']],
    'left, wall left of d5' => ['d5', 'c5v', ['d4', 'd6']],
    'right, wall right of f5' => ['f5', 'f5v', ['f4', 'f6']],
]);

test('a wall beside the jumped pawn removes that sidestep only', function () {
    // straight jump walled off by e6h; d6v closes d6|e6 → only f6 remains
    expect(moves('e5', ['north' => 'e6'], 'e6h', 'd6v'))->toBe(['d5', 'e4', 'f5', 'f6'])
        // mirror: straight walled off by d6h; e6v closes e6|f6 → only d6 remains
        ->and(moves('e5', ['north' => 'e6'], 'd6h', 'e6v'))->toBe(['d5', 'd6', 'e4', 'f5']);
});

test('an occupied sidestep square is not available', function () {
    expect(moves('e5', ['north' => 'e6', 'west' => 'd6'], 'e6h'))->toBe(['d5', 'e4', 'f5', 'f6']);
});

test('a sidestep off the board is not available', function () {
    // South on a8, North on a9 at the edge: straight is off-board, left sidestep is off-board too
    expect(moves('a8', ['north' => 'a9']))->toBe(['a7', 'b8', 'b9']);
});

test('sidesteps are never available without a pawn to jump', function () {
    expect(moves('e5', [], 'e6h'))->toBe(['d5', 'e4', 'e6', 'f5']);
});

test('several adjacent pawns are each handled independently', function () {
    // North above (open behind → straight jump), East to the right (wall behind → sidesteps)
    expect(moves('e5', ['north' => 'e6', 'east' => 'f5'], 'f5v'))
        ->toBe(['d5', 'e4', 'e7', 'f4', 'f6']);
});

// ----------------------------------------------------------------------- §4.4 no legal move

test('a pawn hemmed in by pawns and walls can have no legal move', function () {
    // South in the a1 corner, North on a2 with a wall above it, West on b1 with a wall right of it,
    // and East on b2 so neither sidestep is free.
    expect(moves('a1', ['north' => 'a2', 'west' => 'b1', 'east' => 'b2'], 'a2h', 'b1v'))->toBe([]);
});

// ----------------------------------------------------------------------- validation API

test('isLegal agrees with the target list', function () {
    $board = Board::withWalls([Wall::fromNotation('e6h')]);
    $pawns = ['south' => Position::fromNotation('e5'), 'north' => Position::fromNotation('e6')];

    expect(PawnMoves::isLegal($board, Side::South, $pawns, Position::fromNotation('d6')))->toBeTrue()
        ->and(PawnMoves::isLegal($board, Side::South, $pawns, Position::fromNotation('e7')))->toBeFalse()
        ->and(PawnMoves::isLegal($board, Side::South, $pawns, Position::fromNotation('e3')))->toBeFalse();
});

test('asking for a side with no pawn is a programming error', function () {
    PawnMoves::legalTargets(Board::empty(), Side::East, ['south' => Side::South->start()]);
})->throws(InvalidArgumentException::class);

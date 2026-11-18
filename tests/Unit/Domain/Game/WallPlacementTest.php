<?php

declare(strict_types=1);

use App\Domain\Game\Board;
use App\Domain\Game\Direction;
use App\Domain\Game\Orientation;
use App\Domain\Game\PathFinder;
use App\Domain\Game\Position;
use App\Domain\Game\Side;
use App\Domain\Game\Wall;
use App\Domain\Game\WallPlacementError;
use App\Domain\Game\WallValidator;

/**
 * Wall notation: anchor square (lower-left of the 2×2 block the wall's centre touches) + h|v.
 *   "e1h" → horizontal wall above e1 and f1.
 *   "e1v" → vertical wall right of e1 and e2.
 */
function board(string ...$walls): Board
{
    return Board::withWalls(array_map(Wall::fromNotation(...), $walls));
}

/** @return array<string, Position> keyed by Side value */
function startPawns(Side ...$sides): array
{
    $sides = $sides ?: [Side::South, Side::North];
    $pawns = [];
    foreach ($sides as $side) {
        $pawns[$side->value] = $side->start();
    }

    return $pawns;
}

function check(Board $board, string $wall, ?array $pawns = null): ?WallPlacementError
{
    return WallValidator::validate($board, Wall::fromNotation($wall), $pawns ?? startPawns());
}

// ----------------------------------------------------------------------- notation

test('wall notation round-trips', function () {
    $w = Wall::fromNotation('e3h');

    expect($w->col)->toBe(4)
        ->and($w->row)->toBe(2)
        ->and($w->orientation)->toBe(Orientation::Horizontal)
        ->and($w->notation())->toBe('e3h')
        ->and(Wall::fromNotation('a1v')->orientation)->toBe(Orientation::Vertical);
});

test('wall anchors off the board are rejected', function (int $col, int $row) {
    new Wall($col, $row, Orientation::Horizontal);
})->with([[-1, 0], [0, -1], [9, 0], [0, 9]])->throws(InvalidArgumentException::class);

test('malformed wall notation is rejected', function (string $n) {
    Wall::fromNotation($n);
})->with(['', 'e3', 'e3x', 'z3h', 'e0h', 'e10v'])->throws(InvalidArgumentException::class);

// ----------------------------------------------------------------------- blocking movement

test('a horizontal wall blocks vertical movement across two columns', function () {
    $b = board('e1h'); // between rows 1|2 for columns e and f

    expect($b->isBlocked(Position::fromNotation('e1'), Direction::Up))->toBeTrue()
        ->and($b->isBlocked(Position::fromNotation('f1'), Direction::Up))->toBeTrue()
        ->and($b->isBlocked(Position::fromNotation('e2'), Direction::Down))->toBeTrue()
        ->and($b->isBlocked(Position::fromNotation('f2'), Direction::Down))->toBeTrue()
        // neighbours of the wall are unaffected
        ->and($b->isBlocked(Position::fromNotation('d1'), Direction::Up))->toBeFalse()
        ->and($b->isBlocked(Position::fromNotation('g1'), Direction::Up))->toBeFalse()
        ->and($b->isBlocked(Position::fromNotation('e1'), Direction::Right))->toBeFalse();
});

test('a vertical wall blocks horizontal movement across two rows', function () {
    $b = board('e1v'); // between columns e|f for rows 1 and 2

    expect($b->isBlocked(Position::fromNotation('e1'), Direction::Right))->toBeTrue()
        ->and($b->isBlocked(Position::fromNotation('e2'), Direction::Right))->toBeTrue()
        ->and($b->isBlocked(Position::fromNotation('f1'), Direction::Left))->toBeTrue()
        ->and($b->isBlocked(Position::fromNotation('f2'), Direction::Left))->toBeTrue()
        ->and($b->isBlocked(Position::fromNotation('e3'), Direction::Right))->toBeFalse()
        ->and($b->isBlocked(Position::fromNotation('e1'), Direction::Up))->toBeFalse();
});

test('the board edge counts as blocked', function () {
    $b = Board::empty();

    expect($b->isBlocked(Position::fromNotation('a1'), Direction::Down))->toBeTrue()
        ->and($b->isBlocked(Position::fromNotation('a1'), Direction::Left))->toBeTrue()
        ->and($b->isBlocked(Position::fromNotation('i9'), Direction::Up))->toBeTrue()
        ->and($b->isBlocked(Position::fromNotation('i9'), Direction::Right))->toBeTrue()
        ->and($b->isBlocked(Position::fromNotation('e5'), Direction::Up))->toBeFalse();
});

test('placing a wall returns a new board and leaves the original untouched', function () {
    $empty = Board::empty();
    $next = $empty->withWall(Wall::fromNotation('e1h'));

    expect($empty->walls())->toBe([])
        ->and(array_map(fn (Wall $w) => $w->notation(), $next->walls()))->toBe(['e1h'])
        ->and($next->hasWall(Wall::fromNotation('e1h')))->toBeTrue();
});

test('the board refuses walls that do not fit on it', function () {
    Board::empty()->withWall(Wall::fromNotation('i1h'));
})->throws(InvalidArgumentException::class);

// ----------------------------------------------------------------------- legality: geometry

test('every anchor from a1 to h8 is a legal first wall in both orientations', function () {
    $legal = 0;
    foreach (range('a', 'h') as $c) {
        foreach (range(1, 8) as $r) {
            foreach (['h', 'v'] as $o) {
                expect(check(Board::empty(), "{$c}{$r}{$o}"))->toBeNull();
                $legal++;
            }
        }
    }
    expect($legal)->toBe(128);
});

test('walls that stick out past the board edge are out of bounds', function (string $wall) {
    expect(check(Board::empty(), $wall))->toBe(WallPlacementError::OutOfBounds);
})->with(['i1h', 'i1v', 'a9h', 'a9v', 'i9h']);

test('the same wall twice overlaps', function () {
    expect(check(board('e5h'), 'e5h'))->toBe(WallPlacementError::Overlap)
        ->and(check(board('e5v'), 'e5v'))->toBe(WallPlacementError::Overlap);
});

test('horizontal walls offset by one column overlap', function () {
    expect(check(board('e5h'), 'd5h'))->toBe(WallPlacementError::Overlap)
        ->and(check(board('e5h'), 'f5h'))->toBe(WallPlacementError::Overlap);
});

test('vertical walls offset by one row overlap', function () {
    expect(check(board('e5v'), 'e4v'))->toBe(WallPlacementError::Overlap)
        ->and(check(board('e5v'), 'e6v'))->toBe(WallPlacementError::Overlap);
});

test('walls may touch end to end', function () {
    expect(check(board('e5h'), 'c5h'))->toBeNull()
        ->and(check(board('e5h'), 'g5h'))->toBeNull()
        ->and(check(board('e5v'), 'e3v'))->toBeNull()
        ->and(check(board('e5v'), 'e7v'))->toBeNull();
});

test('parallel walls in adjacent grooves are fine', function () {
    expect(check(board('e5h'), 'e6h'))->toBeNull()
        ->and(check(board('e5v'), 'f5v'))->toBeNull();
});

test('perpendicular walls crossing at the same midpoint are illegal', function () {
    expect(check(board('e5h'), 'e5v'))->toBe(WallPlacementError::Crosses)
        ->and(check(board('e5v'), 'e5h'))->toBe(WallPlacementError::Crosses);
});

test('perpendicular walls forming a T or L are fine', function () {
    // vertical walls touching the end of / next to a horizontal one
    expect(check(board('e5h'), 'd5v'))->toBeNull()
        ->and(check(board('e5h'), 'f5v'))->toBeNull()
        ->and(check(board('e5h'), 'e4v'))->toBeNull()
        ->and(check(board('e5h'), 'e6v'))->toBeNull();
});

// ----------------------------------------------------------------------- legality: path rule

test('a wall that seals a pawn into a corner pocket is illegal', function () {
    // South pawn on a1. a1h closes the top of {a1, b1}; b1v closes the right side of b1.
    $pawns = ['south' => Position::fromNotation('a1'), 'north' => Side::North->start()];

    expect(check(board('a1h'), 'b1v', $pawns))->toBe(WallPlacementError::BlocksPath)
        ->and(check(board('b1v'), 'a1h', $pawns))->toBe(WallPlacementError::BlocksPath);
});

test('closing the last gap in a full barrier is illegal', function () {
    // Barrier between rows 4|5 over columns b–i; the only way through is a4 ↔ a5.
    // a4v closes a4 → b4, so a4 is now reachable only from a3 (below) or a5 (above): still legal.
    $barrier = board('b4h', 'd4h', 'f4h', 'h4h');
    expect(check($barrier, 'a4v'))->toBeNull();

    // a3h closes a3 → a4: nobody can cross the barrier any more → illegal.
    expect(check($barrier->withWall(Wall::fromNotation('a4v')), 'a3h'))->toBe(WallPlacementError::BlocksPath);
});

test('the path rule protects every pawn, including the player placing the wall', function () {
    // Same sealing wall, but now only East and West are on the board and neither needs to cross rows 4|5.
    $b = board('b4h', 'd4h', 'f4h', 'h4h', 'a4v');
    $eastWest = ['west' => Side::West->start(), 'east' => Side::East->start()];

    // a5 (west start) and i5 (east start) are both above the barrier and travel horizontally → still legal.
    expect(check($b, 'a3h', $eastWest))->toBeNull();

    // Add the South pawn (below the barrier, must reach row 9) → now illegal.
    expect(check($b, 'a3h', $eastWest + ['south' => Side::South->start()]))->toBe(WallPlacementError::BlocksPath);
});

test('other pawns do not count as obstacles for the path rule', function () {
    // South pawn in a corridor a1..a9 whose only exit is straight up; North pawn sits in that corridor.
    // Pawns move, walls do not, so the path must still be considered open.
    $b = board('a1v', 'a3v', 'a5v', 'a7v'); // wall off column a from column b, rows 1–8
    $pawns = ['south' => Position::fromNotation('a1'), 'north' => Position::fromNotation('a5')];

    expect(check($b, 'e5h', $pawns))->toBeNull();
});

test('path finder reports reachability and shortest distance', function () {
    $finder = new PathFinder;

    expect($finder->distanceToGoal(Board::empty(), Position::fromNotation('e1'), Side::South))->toBe(8)
        ->and($finder->distanceToGoal(Board::empty(), Position::fromNotation('e9'), Side::South))->toBe(0)
        ->and($finder->distanceToGoal(Board::empty(), Position::fromNotation('a5'), Side::West))->toBe(8)
        // a wall directly in front forces a 1-square detour
        ->and($finder->distanceToGoal(board('e1h'), Position::fromNotation('e1'), Side::South))->toBe(9);

    $pocket = board('a1h', 'b1v');
    expect($finder->distanceToGoal($pocket, Position::fromNotation('a1'), Side::South))->toBeNull()
        ->and($finder->hasPath($pocket, Position::fromNotation('a1'), Side::South))->toBeFalse()
        ->and($finder->hasPath($pocket, Position::fromNotation('e1'), Side::South))->toBeTrue();
});

test('legal wall listing on an empty board contains all 128 placements', function () {
    expect(WallValidator::legalWalls(Board::empty(), startPawns(Side::South, Side::West, Side::North, Side::East)))
        ->toHaveCount(128);
});

test('legal wall listing excludes overlaps, crossings and path-blockers', function () {
    $b = board('e5h');
    $legal = array_map(fn (Wall $w) => $w->notation(), WallValidator::legalWalls($b, startPawns()));

    expect($legal)->not->toContain('e5h') // same
        ->not->toContain('d5h')           // overlap
        ->not->toContain('f5h')           // overlap
        ->not->toContain('e5v')           // crossing
        ->toContain('c5h')
        ->toHaveCount(128 - 4);

    // Listing and validate() must agree for every candidate.
    foreach (Wall::all() as $w) {
        expect(in_array($w->notation(), $legal, true))->toBe(check($b, $w->notation()) === null);
    }
});

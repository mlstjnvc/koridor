<?php

declare(strict_types=1);

use App\Domain\Game\Direction;
use App\Domain\Game\Position;
use App\Domain\Game\Side;

test('notation round-trips for every square', function () {
    for ($col = 0; $col < 9; $col++) {
        for ($row = 0; $row < 9; $row++) {
            $p = new Position($col, $row);
            expect(Position::fromNotation($p->notation())->equals($p))->toBeTrue();
        }
    }

    expect(Position::fromNotation('a1')->equals(new Position(0, 0)))->toBeTrue()
        ->and(Position::fromNotation('i9')->equals(new Position(8, 8)))->toBeTrue()
        ->and((new Position(4, 0))->notation())->toBe('e1');
});

test('positions outside the board are rejected', function (int $col, int $row) {
    new Position($col, $row);
})->with([[-1, 0], [0, -1], [9, 0], [0, 9]])->throws(InvalidArgumentException::class);

test('malformed notation is rejected', function (string $notation) {
    Position::fromNotation($notation);
})->with(['', 'j1', 'a0', 'a10', 'e', '1e', 'E1x'])->throws(InvalidArgumentException::class);

test('stepping returns the neighbouring square or null at the edge', function () {
    $e1 = Position::fromNotation('e1');

    expect($e1->step(Direction::Up)?->notation())->toBe('e2')
        ->and($e1->step(Direction::Left)?->notation())->toBe('d1')
        ->and($e1->step(Direction::Right)?->notation())->toBe('f1')
        ->and($e1->step(Direction::Down))->toBeNull()
        ->and(Position::fromNotation('a5')->step(Direction::Left))->toBeNull()
        ->and(Position::fromNotation('i5')->step(Direction::Right))->toBeNull()
        ->and(Position::fromNotation('e9')->step(Direction::Up))->toBeNull();
});

test('each side starts in the middle of its edge and aims at the opposite edge', function () {
    expect(Side::South->start()->notation())->toBe('e1')
        ->and(Side::West->start()->notation())->toBe('a5')
        ->and(Side::North->start()->notation())->toBe('e9')
        ->and(Side::East->start()->notation())->toBe('i5');

    foreach (['a9', 'e9', 'i9'] as $sq) {
        expect(Side::South->isGoal(Position::fromNotation($sq)))->toBeTrue();
    }
    foreach (['a1', 'e1', 'i1'] as $sq) {
        expect(Side::North->isGoal(Position::fromNotation($sq)))->toBeTrue();
    }
    foreach (['i1', 'i5', 'i9'] as $sq) {
        expect(Side::West->isGoal(Position::fromNotation($sq)))->toBeTrue();
    }
    foreach (['a1', 'a5', 'a9'] as $sq) {
        expect(Side::East->isGoal(Position::fromNotation($sq)))->toBeTrue();
    }

    expect(Side::South->isGoal(Position::fromNotation('e8')))->toBeFalse()
        ->and(Side::West->isGoal(Position::fromNotation('h5')))->toBeFalse();
});

test('directions know their opposite and perpendiculars', function () {
    expect(Direction::Up->opposite())->toBe(Direction::Down)
        ->and(Direction::Left->opposite())->toBe(Direction::Right)
        ->and(Direction::Up->perpendicular())->toBe([Direction::Left, Direction::Right])
        ->and(Direction::Right->perpendicular())->toBe([Direction::Up, Direction::Down]);
});

<?php

declare(strict_types=1);

use App\Domain\Game\ActionError;
use App\Domain\Game\Engine;
use App\Domain\Game\GameState;
use App\Domain\Game\GameStatus;
use App\Domain\Game\IllegalAction;
use App\Domain\Game\MovePawn;
use App\Domain\Game\PathFinder;
use App\Domain\Game\PlaceWall;
use App\Domain\Game\Position;
use App\Domain\Game\Side;
use App\Domain\Game\Wall;

function pawn(string $square): MovePawn
{
    return new MovePawn(Position::fromNotation($square));
}

function wall(string $notation): PlaceWall
{
    return new PlaceWall(Wall::fromNotation($notation));
}

/** Applies a script of [side, action] pairs and returns the final state. */
function play(GameState $state, array $script): GameState
{
    foreach ($script as [$side, $action]) {
        $state = Engine::apply($state, $side, $action)->state;
    }

    return $state;
}

function rejection(GameState $state, Side $side, MovePawn|PlaceWall $action): ActionError
{
    try {
        Engine::apply($state, $side, $action);
    } catch (IllegalAction $e) {
        return $e->error;
    }

    throw new RuntimeException('Expected the action to be rejected.');
}

// ----------------------------------------------------------------------- setup

test('new games seat players clockwise with the right number of walls', function (int $count, array $sides, int $walls) {
    $state = GameState::start($count);

    expect($state->players)->toBe($sides)
        ->and($state->current)->toBe(Side::South)
        ->and($state->status)->toBe(GameStatus::Playing)
        ->and($state->winner)->toBeNull()
        ->and($state->turn)->toBe(1)
        ->and($state->board->walls())->toBe([]);

    foreach ($sides as $side) {
        expect($state->pawns[$side->value]->equals($side->start()))->toBeTrue()
            ->and($state->wallsLeft[$side->value])->toBe($walls);
    }
})->with([
    '2 players' => [2, [Side::South, Side::North], 10],
    '3 players' => [3, [Side::South, Side::West, Side::North], 6],
    '4 players' => [4, [Side::South, Side::West, Side::North, Side::East], 5],
]);

test('only 2, 3 or 4 players are supported', function (int $count) {
    GameState::start($count);
})->with([0, 1, 5])->throws(InvalidArgumentException::class);

// ----------------------------------------------------------------------- turns

test('turns rotate clockwise and wrap around', function () {
    $state = GameState::start(3);
    $order = [];
    $moves = [Side::South->value => ['e2', 'e3'], Side::West->value => ['b5', 'c5'], Side::North->value => ['e8', 'e7']];

    for ($round = 0; $round < 2; $round++) {
        foreach ([Side::South, Side::West, Side::North] as $side) {
            $order[] = $state->current;
            $state = Engine::apply($state, $side, pawn($moves[$side->value][$round]))->state;
        }
    }

    expect($order)->toBe([Side::South, Side::West, Side::North, Side::South, Side::West, Side::North])
        ->and($state->current)->toBe(Side::South)
        ->and($state->turn)->toBe(7);
});

test('acting out of turn is rejected', function () {
    expect(rejection(GameState::start(2), Side::North, pawn('e8')))->toBe(ActionError::NotYourTurn);
});

test('a side that is not seated cannot act', function () {
    expect(rejection(GameState::start(2), Side::East, pawn('h5')))->toBe(ActionError::NotYourTurn);
});

test('apply never mutates the previous state', function () {
    $before = GameState::start(2);
    $snapshot = $before->toArray();

    Engine::apply($before, Side::South, wall('e3h'));

    expect($before->toArray())->toBe($snapshot);
});

// ----------------------------------------------------------------------- pawn moves

test('a legal pawn move updates the position', function () {
    $state = Engine::apply(GameState::start(2), Side::South, pawn('e2'))->state;

    expect($state->pawns['south']->notation())->toBe('e2')
        ->and($state->current)->toBe(Side::North);
});

test('an illegal pawn move is rejected', function (string $to) {
    expect(rejection(GameState::start(2), Side::South, pawn($to)))->toBe(ActionError::IllegalPawnMove);
})->with(['e1', 'e3', 'd2', 'a9']);

// ----------------------------------------------------------------------- walls

test('placing a wall uses one of the player\'s walls', function () {
    $state = Engine::apply(GameState::start(2), Side::South, wall('e8h'))->state;

    expect($state->wallsLeft)->toBe(['south' => 9, 'north' => 10])
        ->and($state->board->hasWall(Wall::fromNotation('e8h')))->toBeTrue()
        ->and($state->current)->toBe(Side::North);
});

test('wall rejections carry the specific reason', function () {
    $state = Engine::apply(GameState::start(2), Side::South, wall('e5h'))->state;

    expect(rejection($state, Side::North, wall('e5h')))->toBe(ActionError::WallOverlap)
        ->and(rejection($state, Side::North, wall('e5v')))->toBe(ActionError::WallCrosses)
        ->and(rejection($state, Side::North, wall('i5h')))->toBe(ActionError::WallOutOfBounds);
});

test('a wall cutting off any pawn is rejected', function () {
    // Barrier at rows 4|5 over b–i, then a4v; the only crossing left is a3 → a4 → a5.
    $state = play(GameState::start(2), [
        [Side::South, wall('b4h')], [Side::North, wall('d4h')],
        [Side::South, wall('f4h')], [Side::North, wall('h4h')],
        [Side::South, wall('a4v')],
    ]);

    expect(rejection($state, Side::North, wall('a3h')))->toBe(ActionError::WallBlocksPath);
});

test('a player with no walls left can only move', function () {
    $state = GameState::start(4); // 5 walls each
    $spots = ['a2h', 'c2h', 'e2h', 'g2h', 'a7h', 'c7h', 'e7h', 'g7h', 'b4v', 'd4v',
        'f4v', 'h4v', 'b6v', 'd6v', 'f6v', 'h6v', 'a3v', 'c5h', 'g5h', 'e4v'];

    foreach ($spots as $w) {
        $state = Engine::apply($state, $state->current, wall($w))->state;
    }

    expect($state->wallsLeft)->toBe(['south' => 0, 'west' => 0, 'north' => 0, 'east' => 0])
        ->and(rejection($state, Side::South, wall('a9v')))->toBe(ActionError::NoWallsLeft)
        ->and(Engine::legalWalls($state))->toBe([]);
});

// ----------------------------------------------------------------------- winning

test('reaching the goal edge wins and ends the game immediately', function () {
    // North shuffles along row 9's neighbour squares while South marches up column e.
    $north = ['d9', 'c9', 'd9', 'c9', 'd9', 'c9', 'd9'];
    $state = GameState::start(2);

    foreach (['e2', 'e3', 'e4', 'e5', 'e6', 'e7', 'e8'] as $i => $sq) {
        $state = Engine::apply($state, Side::South, pawn($sq))->state;
        $state = Engine::apply($state, Side::North, pawn($north[$i]))->state;
    }

    $result = Engine::apply($state, Side::South, pawn('e9'));

    expect($result->state->status)->toBe(GameStatus::Finished)
        ->and($result->state->winner)->toBe(Side::South)
        ->and($result->state->current)->toBe(Side::South) // no turn advance after a win
        ->and(Engine::legalPawnTargets($result->state))->toBe([])
        ->and(Engine::legalWalls($result->state))->toBe([])
        ->and(rejection($result->state, Side::North, pawn('d8')))->toBe(ActionError::GameOver);
});

test('in a 4-player game the first arrival wins and nobody plays on', function () {
    // West walks a5 → i5 while the others shuffle. East alternates i4/i5 and is on i4
    // (odd rounds) when West makes the winning step in round 8.
    $state = GameState::start(4);
    $shuffle = [
        'south' => ['d1', 'e1'], 'north' => ['d9', 'e9'], 'east' => ['i4', 'i5'],
    ];

    for ($step = 1; $step <= 8; $step++) {
        foreach ($state->players as $side) {
            $target = $side === Side::West
                ? chr(ord('a') + $step).'5'
                : $shuffle[$side->value][($step - 1) % 2];

            $state = Engine::apply($state, $side, pawn($target))->state;
            if ($state->status === GameStatus::Finished) {
                break 2;
            }
        }
    }

    expect($state->status)->toBe(GameStatus::Finished)
        ->and($state->winner)->toBe(Side::West)
        ->and($state->pawns['west']->notation())->toBe('i5');
});

// ----------------------------------------------------------------------- automatic pass (§4.4)

/**
 * 3-player position where South is stuck but every pawn still has a wall-free route:
 * column a is walled off from column b for rows 1–8 (a1v, a3v, a5v, a7v), open at a9.
 * South (a1, no walls) has North on a2 and West on a3 above it: the jump is blocked by
 * West, the right sidestep by a1v, the left one by the board edge.
 */
function trappedSouth(string $current): GameState
{
    return GameState::fromArray([
        'players' => ['south', 'west', 'north'],
        'pawns' => ['south' => 'a1', 'west' => 'a3', 'north' => 'a2'],
        'walls' => ['a1v', 'a3v', 'a5v', 'a7v'],
        'walls_left' => ['south' => 0, 'west' => 2, 'north' => 2],
        'current' => $current,
        'status' => 'playing',
        'winner' => null,
        'turn' => 10,
    ]);
}

test('a player with no legal action is passed automatically', function () {
    $result = Engine::apply(trappedSouth('north'), Side::North, wall('h8h'));

    expect($result->passed)->toBe([Side::South])
        ->and($result->state->current)->toBe(Side::West)
        ->and($result->state->turn)->toBe(12) // North's turn + South's automatic pass
        ->and($result->state->wallsLeft['north'])->toBe(1);
});

test('no pass happens once the trapped player can move again', function () {
    // North jumps over West to a4, freeing a2 for South.
    $result = Engine::apply(trappedSouth('north'), Side::North, pawn('a4'));

    expect($result->passed)->toBe([])
        ->and($result->state->current)->toBe(Side::South)
        ->and(array_map(fn (Position $p) => $p->notation(), Engine::legalPawnTargets($result->state)))->toBe(['a2']);
});

// ----------------------------------------------------------------------- timeout decline (plan §2)

test('passTurn hands the turn to the next player without changing the board', function () {
    $state = Engine::apply(GameState::start(3), Side::South, wall('e8h'))->state; // West to move

    $result = Engine::passTurn($state);

    expect($result->state->current)->toBe(Side::North)
        ->and($result->state->turn)->toBe($state->turn + 1)
        ->and($result->state->pawns)->toEqual($state->pawns)
        ->and($result->state->board->walls())->toEqual($state->board->walls());
});

test('passTurn on a finished game is rejected', function () {
    $state = GameState::fromArray([...GameState::start(2)->toArray(), 'status' => 'finished', 'winner' => 'south']);

    Engine::passTurn($state);
})->throws(IllegalAction::class);

// ----------------------------------------------------------------------- serialisation

test('state survives a JSON round-trip', function () {
    $state = play(GameState::start(4), [
        [Side::South, wall('e3h')], [Side::West, pawn('b5')], [Side::North, wall('c6v')], [Side::East, pawn('h5')],
    ]);

    $json = json_encode($state->toArray(), JSON_THROW_ON_ERROR);
    $restored = GameState::fromArray(json_decode($json, true, flags: JSON_THROW_ON_ERROR));

    expect($restored->toArray())->toBe($state->toArray())
        ->and($restored->toArray())->toBe([
            'players' => ['south', 'west', 'north', 'east'],
            'pawns' => ['south' => 'e1', 'west' => 'b5', 'north' => 'e9', 'east' => 'h5'],
            'walls' => ['e3h', 'c6v'],
            'walls_left' => ['south' => 4, 'west' => 5, 'north' => 4, 'east' => 5],
            'current' => 'south',
            'status' => 'playing',
            'winner' => null,
            'turn' => 5,
        ]);
});

test('malformed stored state is rejected', function (array $override) {
    GameState::fromArray([...GameState::start(2)->toArray(), ...$override]);
})->with([
    'unknown side' => [['current' => 'up']],
    'current not seated' => [['current' => 'east']],
    'bad square' => [['pawns' => ['south' => 'z1', 'north' => 'e9']]],
    'missing pawn' => [['pawns' => ['south' => 'e1']]],
    'duplicate players' => [['players' => ['south', 'south']]],
    'too many players' => [['players' => ['south', 'west', 'north', 'east', 'south']]],
    'walls not a list' => [['walls' => ['x' => 'e3h']]],
    'bad status' => [['status' => 'paused']],
    'bad turn' => [['turn' => '3']],
    'winner not seated' => [['winner' => 'east']],
])->throws(InvalidArgumentException::class);

// ----------------------------------------------------------------------- listing ⇔ apply, random playouts

/**
 * Plays random but goal-biased games and, at every turn, checks that the legal listings
 * and Engine::apply() agree on all 81 squares and all 128 wall placements.
 */
test('legal listings always agree with apply in random games', function (int $players, int $seed) {
    mt_srand($seed);
    $state = GameState::start($players);
    $finder = new PathFinder;
    $allSquares = [];
    for ($c = 0; $c < 9; $c++) {
        for ($r = 0; $r < 9; $r++) {
            $allSquares[] = new Position($c, $r);
        }
    }

    for ($guard = 0; $state->status === GameStatus::Playing; $guard++) {
        expect($guard)->toBeLessThan(500);
        $side = $state->current;

        $targets = array_map(fn (Position $p) => $p->notation(), Engine::legalPawnTargets($state));
        $walls = array_map(fn (Wall $w) => $w->notation(), Engine::legalWalls($state));
        expect($targets !== [] || $walls !== [])->toBeTrue(); // current player can always act

        foreach ($allSquares as $sq) {
            $accepted = true;
            try {
                Engine::apply($state, $side, new MovePawn($sq));
            } catch (IllegalAction) {
                $accepted = false;
            }
            expect($accepted)->toBe(in_array($sq->notation(), $targets, true));
        }
        foreach (Wall::all() as $w) {
            $accepted = true;
            try {
                Engine::apply($state, $side, new PlaceWall($w));
            } catch (IllegalAction) {
                $accepted = false;
            }
            expect($accepted)->toBe(in_array($w->notation(), $walls, true));
        }

        // Choose: 25% wall (if any), else the move that gets closest to goal (ties random), 20% random move.
        if ($walls !== [] && mt_rand(1, 4) === 1) {
            $action = new PlaceWall(Wall::fromNotation($walls[array_rand($walls)]));
        } elseif ($targets !== [] && mt_rand(1, 5) > 1) {
            usort($targets, fn ($a, $b) => $finder->distanceToGoal($state->board, Position::fromNotation($a), $side)
                <=> $finder->distanceToGoal($state->board, Position::fromNotation($b), $side) ?: mt_rand(-1, 1));
            $action = new MovePawn(Position::fromNotation($targets[0]));
        } elseif ($targets !== []) {
            $action = new MovePawn(Position::fromNotation($targets[array_rand($targets)]));
        } else {
            $action = new PlaceWall(Wall::fromNotation($walls[array_rand($walls)]));
        }

        $state = Engine::apply($state, $side, $action)->state;

        foreach ($state->wallsLeft as $left) {
            expect($left)->toBeGreaterThanOrEqual(0);
        }
    }

    expect($state->winner)->not->toBeNull()
        ->and($state->winner->isGoal($state->pawns[$state->winner->value]))->toBeTrue();
})->with([
    '2p seed 1' => [2, 1], '2p seed 2' => [2, 2],
    '3p seed 3' => [3, 3], '3p seed 4' => [3, 4],
    '4p seed 5' => [4, 5], '4p seed 6' => [4, 6],
]);

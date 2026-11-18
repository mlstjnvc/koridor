<?php

declare(strict_types=1);

namespace App\Domain\Game;

/** Why an action was rejected. Values are stable API reason codes. */
enum ActionError: string
{
    case GameOver = 'game_over';
    case NotYourTurn = 'not_your_turn';
    case IllegalPawnMove = 'illegal_pawn_move';
    case NoWallsLeft = 'no_walls_left';
    case WallOutOfBounds = 'wall_out_of_bounds';
    case WallOverlap = 'wall_overlap';
    case WallCrosses = 'wall_crosses';
    case WallBlocksPath = 'wall_blocks_path';

    public static function fromWallError(WallPlacementError $error): self
    {
        return self::from($error->value);
    }
}

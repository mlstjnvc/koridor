<?php

declare(strict_types=1);

namespace App\Domain\Game;

/** Why a wall placement was rejected. Values are stable API reason codes. */
enum WallPlacementError: string
{
    case OutOfBounds = 'wall_out_of_bounds';
    case Overlap = 'wall_overlap';
    case Crosses = 'wall_crosses';
    case BlocksPath = 'wall_blocks_path';
}

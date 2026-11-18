<?php

declare(strict_types=1);

namespace App\Domain\Game;

enum Orientation: string
{
    case Horizontal = 'h';
    case Vertical = 'v';
}

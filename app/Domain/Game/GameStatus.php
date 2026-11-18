<?php

declare(strict_types=1);

namespace App\Domain\Game;

enum GameStatus: string
{
    case Playing = 'playing';
    case Finished = 'finished';
}

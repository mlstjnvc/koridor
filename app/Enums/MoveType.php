<?php

namespace App\Enums;

enum MoveType: string
{
    case Pawn = 'pawn';
    case Wall = 'wall';
    case Pass = 'pass';
}

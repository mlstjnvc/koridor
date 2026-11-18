<?php

declare(strict_types=1);

namespace App\Domain\Game;

final readonly class PlaceWall implements Action
{
    public function __construct(public Wall $wall) {}
}

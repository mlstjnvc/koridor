<?php

declare(strict_types=1);

namespace App\Domain\Game;

final readonly class MovePawn implements Action
{
    public function __construct(public Position $to) {}
}

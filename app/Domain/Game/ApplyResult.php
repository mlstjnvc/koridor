<?php

declare(strict_types=1);

namespace App\Domain\Game;

final readonly class ApplyResult
{
    /** @param list<Side> $passed players skipped automatically because they had no legal action */
    public function __construct(public GameState $state, public array $passed = []) {}
}

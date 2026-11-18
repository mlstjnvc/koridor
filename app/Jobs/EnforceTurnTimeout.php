<?php

namespace App\Jobs;

use App\Actions\Matches\TimeOutTurn;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Dispatched with a delay until a turn's deadline; pauses the match if that turn is still running. */
class EnforceTurnTimeout implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $matchId, public readonly int $turn) {}

    public function handle(TimeOutTurn $timeOut): void
    {
        $timeOut($this->matchId, $this->turn);
    }
}

<?php

namespace App\Services;

use App\Enums\MatchMode;
use App\Jobs\EnforceTurnTimeout;
use App\Models\GameMatch;

/**
 * Starts the per-turn countdown for online matches (pass-and-play is untimed).
 * The deadline lives on the match; a delayed job pauses the match when it passes,
 * and the move endpoint refuses moves that arrive after it.
 */
class TurnClock
{
    /** Sets the deadline for the turn now starting and schedules its timeout. Does not save. */
    public function start(GameMatch $match): void
    {
        if ($match->mode !== MatchMode::Online) {
            $match->turn_deadline_at = null;

            return;
        }

        $seconds = $match->game()->value('turn_seconds');
        $deadline = now()->addSeconds(is_numeric($seconds) ? (int) $seconds : (int) config('game.turn_seconds'))->ceilSecond();
        $match->turn_deadline_at = $deadline;

        $turn = (int) ($match->state['turn'] ?? 0);
        EnforceTurnTimeout::dispatch($match->id, $turn)->delay($deadline)->afterCommit();
    }

    /** No clock (extended turn or match over). Does not save. */
    public function stop(GameMatch $match): void
    {
        $match->turn_deadline_at = null;
    }
}

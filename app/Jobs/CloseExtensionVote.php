<?php

namespace App\Jobs;

use App\Actions\Matches\ResolveExtensionVote;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Runs when an extension vote window closes: missing votes count as approval. */
class CloseExtensionVote implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $matchId, public readonly int $turn) {}

    public function handle(ResolveExtensionVote $resolve): void
    {
        $resolve($this->matchId, $this->turn);
    }
}

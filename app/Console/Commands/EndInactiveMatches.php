<?php

namespace App\Console\Commands;

use App\Broadcasting\MatchNotifier;
use App\Enums\EndReason;
use App\Enums\MatchStatus;
use App\Models\GameMatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ends unfinished matches with no activity for config('game.inactivity_minutes').
 * "Activity" is any change to the match row (moves, joins, starts), i.e. updated_at.
 * Scheduled every minute in routes/console.php.
 */
class EndInactiveMatches extends Command
{
    protected $signature = 'matches:end-inactive';

    protected $description = 'End unfinished matches that have been idle too long';

    public function handle(MatchNotifier $notifier): int
    {
        $cutoff = now()->subMinutes((int) config('game.inactivity_minutes'));
        $ended = 0;

        $ids = GameMatch::query()
            ->where('status', '!=', MatchStatus::Finished->value)
            ->where('updated_at', '<', $cutoff)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id);

        foreach ($ids as $id) {
            $ended += DB::transaction(function () use ($id, $cutoff, $notifier) {
                /** @var GameMatch|null $match */
                $match = GameMatch::query()->lockForUpdate()->find($id);

                // Re-check under the lock: a move may have landed since the query above.
                if ($match === null || $match->status === MatchStatus::Finished || $match->updated_at >= $cutoff) {
                    return 0;
                }

                $match->finish(EndReason::Inactive);
                $match->save();
                $notifier->matchChanged($match, lobby: true);

                return 1;
            });
        }

        $this->info("Ended {$ended} inactive match(es).");

        return self::SUCCESS;
    }
}

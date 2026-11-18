<?php

namespace App\Console\Commands;

use App\Enums\EndReason;
use App\Enums\MatchStatus;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\User;
use Database\Seeders\GameSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Local-only setup for the Playwright suite (tests/e2e): frees the game slot and
 * (re)creates three dedicated E2E accounts with fresh random passwords, printed as JSON.
 * Also clears the cache (login rate-limit counters). The seeded player accounts are never touched.
 */
class PrepareE2e extends Command
{
    protected $signature = 'e2e:prepare';

    protected $description = 'Prepare the local app for the Playwright end-to-end suite (local only)';

    public const ACCOUNTS = ['e2e-south@e2e.test', 'e2e-north@e2e.test', 'e2e-west@e2e.test'];

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('e2e:prepare only runs in the local or testing environment.');

            return self::FAILURE;
        }

        // The suite logs the same accounts in more often than the login rate limit
        // (5/min per email + IP) allows; the limiter counters live in the cache.
        $this->callSilently('cache:clear');

        $this->callSilently('db:seed', ['--class' => GameSeeder::class, '--force' => true]);
        $game = Game::query()->where('slug', 'luzeri-pobedjuju')->firstOrFail();
        $game->update(['turn_seconds' => (int) config('game.turn_seconds')]);

        // Free the slot without deleting anyone's history.
        GameMatch::query()
            ->where('game_id', $game->id)
            ->where('status', '!=', MatchStatus::Finished->value)
            ->get()
            ->each(function (GameMatch $match) {
                $match->finish(EndReason::Abandoned);
                $match->save();
            });

        $users = [];
        foreach (self::ACCOUNTS as $i => $email) {
            $password = Str::password(20, symbols: false);
            User::query()->updateOrCreate(['email' => $email], [
                'name' => 'E2E '.Str::of($email)->between('e2e-', '@')->title(),
                'password' => $password,
            ])->forceFill(['email_verified_at' => now()])->save();
            $users[] = ['email' => $email, 'password' => $password];
        }

        $this->line((string) json_encode(['game' => $game->slug, 'users' => $users]));

        return self::SUCCESS;
    }
}

<?php

namespace Database\Factories;

use App\Domain\Game\GameState;
use App\Domain\Game\Side;
use App\Enums\MatchMode;
use App\Enums\MatchStatus;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GameMatch>
 */
class GameMatchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'game_id' => Game::factory(),
            'created_by' => User::factory(),
            'mode' => MatchMode::Online,
            'status' => MatchStatus::Waiting,
            'player_count' => 2,
            'state' => null,
            'version' => 0,
        ];
    }

    /** An online match in its waiting room with only the creator (South) seated. */
    public function waitingOnline(int $players = 2, ?User $creator = null): static
    {
        return $this->state([
            'mode' => MatchMode::Online,
            'status' => MatchStatus::Waiting,
            'player_count' => $players,
            'created_by' => $creator->id ?? User::factory(),
        ])->afterCreating(function (GameMatch $match) {
            $match->players()->create(['user_id' => $match->created_by, 'side' => Side::South]);
        });
    }

    /**
     * A started match with every seat filled. Online: one user per side (pass $users to choose them).
     * Pass-and-play: the creator sits on every side.
     *
     * @param  list<User>|null  $users
     */
    public function inProgress(int $players = 2, MatchMode $mode = MatchMode::Online, ?array $users = null): static
    {
        $state = GameState::start($players);

        return $this->state([
            'mode' => $mode,
            'status' => MatchStatus::Playing,
            'player_count' => $players,
            'state' => $state->toArray(),
            'current_side' => $state->current,
            'version' => 1,
            'started_at' => now(),
        ])->afterCreating(function (GameMatch $match) use ($state, $mode, $users) {
            foreach ($state->players as $i => $side) {
                $user = match (true) {
                    $mode === MatchMode::PassAndPlay => $match->created_by,
                    $users !== null => $users[$i]->id,
                    $i === 0 => $match->created_by,
                    default => User::factory()->create()->id,
                };
                $match->players()->create(['user_id' => $user, 'side' => $side]);
            }
        });
    }
}

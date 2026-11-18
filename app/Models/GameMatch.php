<?php

namespace App\Models;

use App\Domain\Game\GameState;
use App\Domain\Game\Side;
use App\Enums\EndReason;
use App\Enums\MatchMode;
use App\Enums\MatchStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GameMatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * One play-through of a {@see Game}. Named GameMatch because `match` is reserved in PHP.
 *
 * `state` holds GameState::toArray(); `current_side`, `winner_side` and `status` are
 * denormalised copies for queries. `version` increases on every state change and is
 * used for optimistic concurrency.
 *
 * @property int $id
 * @property int $game_id
 * @property int $created_by
 * @property MatchMode $mode
 * @property MatchStatus $status
 * @property int $player_count
 * @property array<string, mixed>|null $state
 * @property int $version
 * @property Side|null $current_side
 * @property Side|null $winner_side
 * @property EndReason|null $end_reason
 * @property CarbonImmutable|null $turn_deadline_at
 * @property CarbonImmutable|null $vote_deadline_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Game $game
 * @property-read Collection<int, MatchPlayer> $players
 * @property-read Collection<int, MatchMove> $moves
 * @property-read Collection<int, TurnExtensionVote> $votes
 */
#[Fillable(['game_id', 'created_by', 'mode', 'status', 'player_count', 'state', 'version', 'current_side', 'winner_side', 'end_reason', 'started_at', 'finished_at'])]
class GameMatch extends Model
{
    /** @use HasFactory<GameMatchFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'mode' => MatchMode::class,
            'status' => MatchStatus::class,
            'state' => 'array',
            'version' => 'integer',
            'player_count' => 'integer',
            'current_side' => Side::class,
            'winner_side' => Side::class,
            'end_reason' => EndReason::class,
            'turn_deadline_at' => 'datetime',
            'vote_deadline_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /** @return HasMany<MatchPlayer, $this> */
    public function players(): HasMany
    {
        return $this->hasMany(MatchPlayer::class)->orderBy('id'); // seating order
    }

    /** @return HasMany<MatchMove, $this> */
    public function moves(): HasMany
    {
        return $this->hasMany(MatchMove::class)->orderBy('turn');
    }

    /** @return HasMany<TurnExtensionVote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(TurnExtensionVote::class)->orderBy('id');
    }

    /**
     * Sides that vote on the current player's extension: every other seated side.
     *
     * @return list<Side>
     */
    public function voterSides(): array
    {
        $state = $this->gameState();

        return array_values(array_filter($state->players, fn (Side $s) => $s !== $state->current));
    }

    public function gameState(): GameState
    {
        if ($this->state === null) {
            throw new LogicException("Match {$this->id} has not started.");
        }

        return GameState::fromArray($this->state);
    }

    /** Stores $state and refreshes the denormalised columns. Does not save. */
    public function fillFromState(GameState $state): void
    {
        $this->state = $state->toArray();
        $this->current_side = $state->current;
        $this->winner_side = $state->winner;
    }

    /** Deals the opening position and switches to playing. Does not save. */
    public function begin(): void
    {
        $this->fillFromState(GameState::start($this->player_count));
        $this->status = MatchStatus::Playing;
        $this->started_at = now();
        $this->version = 1;
    }

    /** Marks the match finished. Does not save; bumps the version so clients notice. */
    public function finish(EndReason $reason): void
    {
        $this->status = MatchStatus::Finished;
        $this->end_reason = $reason;
        $this->turn_deadline_at = null;
        $this->vote_deadline_at = null;
        $this->finished_at = now();
        $this->version++;
    }

    public function isCreator(User $user): bool
    {
        return $this->created_by === $user->id;
    }

    public function isPlayer(User $user): bool
    {
        return $this->players->contains('user_id', $user->id);
    }

    /** Whether $user controls $side (in pass-and-play one user controls every side). */
    public function controls(User $user, Side $side): bool
    {
        return $this->players->contains(
            fn (MatchPlayer $p) => $p->user_id === $user->id && $p->side === $side,
        );
    }
}

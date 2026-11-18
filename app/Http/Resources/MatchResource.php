<?php

namespace App\Http\Resources;

use App\Domain\Game\ApplyResult;
use App\Domain\Game\Engine;
use App\Domain\Game\Position;
use App\Domain\Game\Side;
use App\Domain\Game\Wall;
use App\Enums\MatchStatus;
use App\Models\GameMatch;
use App\Models\MatchPlayer;
use App\Models\TurnExtensionVote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Everything a client needs to render a match. `legal` lists what the player on turn
 * may do (computed by the server engine; the client never decides legality).
 *
 * @mixin GameMatch
 */
class MatchResource extends JsonResource
{
    private ?ApplyResult $result = null;

    /** Attach the result of the move that produced this state (adds `passed`). */
    public function withResult(ApplyResult $result): static
    {
        $this->result = $result;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $state = $this->state === null ? null : $this->gameState();
        $this->resource->loadMissing('game');

        return [
            'id' => $this->id,
            'game_id' => $this->game_id,
            'mode' => $this->mode,
            'status' => $this->status,
            'player_count' => $this->player_count,
            'version' => $this->version,
            'winner' => $this->winner_side,
            'end_reason' => $this->end_reason,
            'turn_seconds' => $this->game->turn_seconds,
            'turn_deadline_at' => $this->turn_deadline_at?->toIso8601String(),
            'vote_deadline_at' => $this->vote_deadline_at?->toIso8601String(),
            'players' => $this->players->map(fn (MatchPlayer $p) => [
                'side' => $p->side,
                'user' => ['id' => $p->user_id, 'name' => $p->user->name],
            ])->values(),
            'state' => $state?->toArray(),
            'legal' => $state === null ? null : [
                'pawn' => array_map(fn (Position $p) => $p->notation(), Engine::legalPawnTargets($state)),
                'walls' => array_map(fn (Wall $w) => $w->notation(), Engine::legalWalls($state)),
            ],
            // Millisecond precision so clients can correct for their clock offset.
            'extension' => $this->extension(),
            'server_time' => now()->format('Y-m-d\\TH:i:s.vP'),
        ] + ($this->result === null ? [] : [
            'passed' => array_map(fn (Side $side) => $side->value, $this->result->passed),
        ]);
    }

    /**
     * The open extension vote, if any: who timed out, when the window closes, and each voter's decision so far.
     *
     * @return array{side: string, deadline: string|null, seconds: int, votes: list<array{side: string, decision: string|null}>}|null
     */
    private function extension(): ?array
    {
        if ($this->status !== MatchStatus::AwaitingExtension || $this->state === null) {
            return null;
        }

        $turn = $this->gameState()->turn;
        $cast = $this->votes()->where('turn', $turn)->get()->keyBy(fn (TurnExtensionVote $v) => $v->side->value);

        return [
            'side' => $this->gameState()->current->value,
            'deadline' => $this->vote_deadline_at?->toIso8601String(),
            'seconds' => (int) config('game.extension_vote_seconds'),
            'votes' => array_values(array_map(fn (Side $side) => [
                'side' => $side->value,
                'decision' => $cast->get($side->value)?->decision->value,
            ], $this->resource->voterSides())),
        ];
    }
}

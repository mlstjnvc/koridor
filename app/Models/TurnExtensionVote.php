<?php

namespace App\Models;

use App\Domain\Game\Side;
use App\Enums\VoteDecision;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $game_match_id
 * @property int $turn
 * @property Side $side
 * @property int $user_id
 * @property VoteDecision $decision
 * @property CarbonImmutable $created_at
 */
#[Fillable(['turn', 'side', 'user_id', 'decision'])]
class TurnExtensionVote extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'turn' => 'integer',
            'side' => Side::class,
            'decision' => VoteDecision::class,
            'created_at' => 'datetime',
        ];
    }
}

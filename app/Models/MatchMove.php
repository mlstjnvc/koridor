<?php

namespace App\Models;

use App\Domain\Game\Side;
use App\Enums\MoveType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only log entry: one per turn.
 *
 * @property int $id
 * @property int $game_match_id
 * @property int $turn
 * @property Side $side
 * @property MoveType $type
 * @property string|null $notation
 * @property string|null $reason
 * @property int|null $user_id
 * @property CarbonImmutable $created_at
 */
#[Fillable(['turn', 'side', 'type', 'notation', 'reason', 'user_id'])]
class MatchMove extends Model
{
    public const UPDATED_AT = null;

    public const REASON_NO_LEGAL_ACTION = 'no_legal_action';

    public const REASON_EXTENSION_DECLINED = 'extension_declined';

    protected function casts(): array
    {
        return [
            'side' => Side::class,
            'type' => MoveType::class,
            'turn' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}

<?php

namespace App\Models;

use App\Domain\Game\Side;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $game_match_id
 * @property int $user_id
 * @property Side $side
 */
#[Fillable(['user_id', 'side'])]
class MatchPlayer extends Model
{
    protected function casts(): array
    {
        return ['side' => Side::class];
    }

    /** @return BelongsTo<GameMatch, $this> */
    public function match(): BelongsTo
    {
        return $this->belongsTo(GameMatch::class, 'game_match_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

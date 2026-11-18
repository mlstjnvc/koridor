<?php

namespace App\Http\Resources;

use App\Enums\MatchMode;
use App\Enums\MatchStatus;
use App\Models\GameMatch;
use App\Models\MatchPlayer;
use App\Models\User;

/** Compact view of a game's open match for the lobby and the game page, from $viewer's perspective. */
final class OpenMatchSummary
{
    /** @return array<string, mixed> */
    public static function make(GameMatch $match, User $viewer): array
    {
        $isPlayer = $match->isPlayer($viewer);

        return [
            'id' => $match->id,
            'mode' => $match->mode,
            'status' => $match->status,
            'player_count' => $match->player_count,
            'seats_taken' => $match->players->count(),
            'players' => $match->mode === MatchMode::Online
                ? $match->players->map(fn (MatchPlayer $p) => ['side' => $p->side->value, 'name' => $p->user->name])->values()->all()
                : [],
            'is_player' => $isPlayer,
            'is_creator' => $match->isCreator($viewer),
            'can_join' => $match->mode === MatchMode::Online
                && $match->status === MatchStatus::Waiting
                && ! $isPlayer
                && $match->players->count() < $match->player_count,
        ];
    }
}

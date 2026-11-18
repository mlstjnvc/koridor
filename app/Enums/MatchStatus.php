<?php

namespace App\Enums;

/**
 * Match lifecycle. Timer states (plan §2, T11):
 *   playing ─deadline─► awaiting_extension ─all approve─► extended_turn ─move─► playing
 *                                          └─any decline─► playing (next player)
 */
enum MatchStatus: string
{
    case Waiting = 'waiting';
    case Playing = 'playing';
    case AwaitingExtension = 'awaiting_extension';
    case ExtendedTurn = 'extended_turn';
    case Finished = 'finished';

    /** Whether the current player may submit a move right now. */
    public function acceptsMoves(): bool
    {
        return $this === self::Playing || $this === self::ExtendedTurn;
    }
}

<?php

namespace App\Enums;

enum EndReason: string
{
    case Won = 'won';
    case Abandoned = 'abandoned';   // ended by the match creator
    case Inactive = 'inactive';     // auto-ended after GAME_INACTIVITY_MINUTES without activity
}

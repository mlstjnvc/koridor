<?php

return [
    // Seconds per turn in online matches (default for new games). Pass-and-play is untimed.
    'turn_seconds' => (int) env('GAME_TURN_SECONDS', 30),

    // Seconds the other players have to vote on a timed-out player's extension; silence = approve.
    'extension_vote_seconds' => (int) env('GAME_EXTENSION_VOTE_SECONDS', 30),

    // Unfinished matches (waiting or in play) with no activity for this long are ended automatically.
    'inactivity_minutes' => (int) env('GAME_INACTIVITY_MINUTES', 60),
];

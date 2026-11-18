<?php

namespace App\Http\Controllers;

use App\Actions\Matches\StartMatch;
use App\Enums\MatchStatus;
use App\Http\Requests\StartMatchRequest;
use App\Http\Resources\OpenMatchSummary;
use App\Models\Game;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GameController extends Controller
{
    public function show(Request $request, Game $game): Response
    {
        /** @var User $user */
        $user = $request->user();
        $open = $game->openMatch()->with('players.user')->first();

        return Inertia::render('games/Show', [
            'game' => $game->only(['name', 'slug', 'turn_seconds']),
            'openMatch' => $open ? OpenMatchSummary::make($open, $user) : null,
        ]);
    }

    public function startMatch(StartMatchRequest $request, Game $game, StartMatch $start): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $match = $start($game, $user, $request->mode(), $request->playerCount());

        // Online matches wait for players on the game page; pass-and-play goes straight to the board.
        return $match->status === MatchStatus::Waiting
            ? to_route('games.show', $game)
            : to_route('matches.show', $match);
    }
}

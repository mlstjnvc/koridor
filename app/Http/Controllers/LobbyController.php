<?php

namespace App\Http\Controllers;

use App\Http\Resources\OpenMatchSummary;
use App\Models\Game;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Landing page after login: every active game and its open match, if any. */
class LobbyController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $games = Game::query()
            ->active()
            ->with('openMatch.players.user')
            ->orderBy('name')
            ->get()
            ->map(fn (Game $game) => [
                'name' => $game->name,
                'slug' => $game->slug,
                'open_match' => $game->openMatch ? OpenMatchSummary::make($game->openMatch, $user) : null,
            ]);

        return Inertia::render('Lobby', ['games' => $games]);
    }
}

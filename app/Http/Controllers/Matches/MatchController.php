<?php

namespace App\Http\Controllers\Matches;

use App\Actions\Matches\AbandonMatch;
use App\Actions\Matches\JoinMatch;
use App\Enums\MatchStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\MatchResource;
use App\Models\GameMatch;
use App\Models\MatchPlayer;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MatchController extends Controller
{
    /** Inertia page for browsers; JSON for clients resyncing after a reconnect. */
    public function show(Request $request, GameMatch $match): Response|MatchResource|RedirectResponse
    {
        $match->load(['players.user', 'game']);
        $resource = new MatchResource($match);

        if ($request->expectsJson()) {
            return $resource;
        }

        // No board yet: the waiting room lives on the game page.
        if ($match->status === MatchStatus::Waiting) {
            return to_route('games.show', $match->game);
        }

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('matches/Show', [
            'match' => $resource,
            'game' => $match->game->only(['name', 'slug']),
            // Sides this viewer may play: all of them in pass-and-play, none for spectators.
            'controls' => $match->players
                ->filter(fn (MatchPlayer $p) => $p->user_id === $user->id)
                ->map(fn (MatchPlayer $p) => $p->side->value)
                ->values(),
            'isCreator' => $match->isCreator($user),
        ]);
    }

    public function join(Request $request, GameMatch $match, JoinMatch $join): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $joined = $join($match, $user);

        return $joined->status === MatchStatus::Playing
            ? to_route('matches.show', $joined)
            : to_route('games.show', $joined->game);
    }

    public function abandon(Request $request, GameMatch $match, AbandonMatch $abandon): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $abandon($match, $user);

        return to_route('games.show', $match->game);
    }
}

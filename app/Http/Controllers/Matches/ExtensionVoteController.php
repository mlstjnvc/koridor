<?php

namespace App\Http\Controllers\Matches;

use App\Actions\Matches\CastExtensionVote;
use App\Enums\VoteDecision;
use App\Http\Controllers\Controller;
use App\Http\Resources\MatchResource;
use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExtensionVoteController extends Controller
{
    public function __invoke(Request $request, GameMatch $match, CastExtensionVote $cast): MatchResource
    {
        $data = $request->validate(['decision' => ['required', Rule::enum(VoteDecision::class)]]);

        /** @var User $user */
        $user = $request->user();
        $updated = $cast($match, $user, VoteDecision::from($data['decision']));

        return new MatchResource($updated->load('players.user'));
    }
}

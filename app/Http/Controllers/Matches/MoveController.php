<?php

namespace App\Http\Controllers\Matches;

use App\Actions\Matches\SubmitMove;
use App\Http\Controllers\Controller;
use App\Http\Requests\SubmitMoveRequest;
use App\Http\Resources\MatchResource;
use App\Models\GameMatch;
use App\Models\User;

class MoveController extends Controller
{
    public function __invoke(SubmitMoveRequest $request, GameMatch $match, SubmitMove $submit): MatchResource
    {
        /** @var User $user */
        $user = $request->user();
        $match->loadMissing('players');

        ['match' => $updated, 'result' => $result] = $submit($match, $user, $request->action(), $request->expectedVersion());

        return (new MatchResource($updated->load('players.user')))->withResult($result);
    }
}

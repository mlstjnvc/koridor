<?php

namespace App\Exceptions;

use App\Domain\Game\ActionError;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A move the server refused. Rendered as {"error": "<code>", "message": "..."} with:
 *   403 not a player · 409 state conflicts (turn, version, match status) · 422 rule violations.
 */
class MoveRejected extends RuntimeException
{
    /** @param array<string, mixed> $extra */
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status,
        string $message,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public static function notAPlayer(): self
    {
        return new self('not_a_player', 403, 'You are not playing in this match.');
    }

    public static function versionConflict(int $current): self
    {
        return new self('version_conflict', 409, 'The match has changed; reload and try again.', ['version' => $current]);
    }

    public static function notYourTurn(): self
    {
        return new self(ActionError::NotYourTurn->value, 409, 'It is not your turn.');
    }

    public static function noVoteOpen(): self
    {
        return new self('no_vote_open', 409, 'There is no extension vote open right now.');
    }

    public static function notAVoter(): self
    {
        return new self('not_a_voter', 403, 'Only the other players in this match can vote.');
    }

    public static function alreadyVoted(): self
    {
        return new self('already_voted', 409, 'You have already voted.');
    }

    public static function voteClosed(): self
    {
        return new self('vote_closed', 409, 'The vote has closed; the extension was granted.');
    }

    public static function turnTimedOut(): self
    {
        return new self('turn_timed_out', 409, 'Time is up for this turn; the other players are voting on an extension.');
    }

    public static function notAccepting(string $code): self
    {
        return new self($code, 409, match ($code) {
            'match_not_started' => 'The match has not started yet.',
            'awaiting_extension' => 'The turn timed out; waiting for the other players to vote.',
            default => 'The match is over.',
        });
    }

    public static function fromEngine(ActionError $error): self
    {
        $status = in_array($error, [ActionError::GameOver, ActionError::NotYourTurn], true) ? 409 : 422;

        return new self($error->value, $status, match ($error) {
            ActionError::GameOver => 'The match is over.',
            ActionError::NotYourTurn => 'It is not your turn.',
            ActionError::IllegalPawnMove => 'Your pawn cannot move there.',
            ActionError::NoWallsLeft => 'You have no walls left.',
            ActionError::WallOutOfBounds => 'That wall does not fit on the board.',
            ActionError::WallOverlap => 'That wall overlaps another wall.',
            ActionError::WallCrosses => 'That wall crosses another wall.',
            ActionError::WallBlocksPath => 'That wall would leave a player with no way to their goal.',
        });
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => $this->errorCode, 'message' => $this->getMessage(), ...$this->extra], $this->status);
    }
}

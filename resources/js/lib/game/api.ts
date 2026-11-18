import { xsrfToken } from '@/lib/game/http';
import { show } from '@/routes/matches';
import { store as storeVote } from '@/routes/matches/extension-votes';
import { store } from '@/routes/matches/moves';
import type { MatchData, MoveBody, VoteDecision } from '@/types/game';

/** A move the server refused: {error, message} with 403/409/422, or a validation error. */
export class MoveError extends Error {
    constructor(
        public readonly status: number,
        public readonly code: string,
        message: string,
    ) {
        super(message);
    }

    get isConflict(): boolean {
        return this.status === 409;
    }
}

async function request(
    url: string,
    init: RequestInit = {},
): Promise<MatchData> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...init,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
    });

    const body = await response.json().catch(() => ({}));

    if (!response.ok) {
        throw new MoveError(
            response.status,
            body.error ?? (response.status === 422 ? 'invalid' : 'error'),
            body.message ?? 'Something went wrong. Please try again.',
        );
    }

    return body.data as MatchData;
}

export function submitMove(
    matchId: number,
    move: MoveBody,
    version: number,
): Promise<MatchData> {
    return request(store.url(matchId), {
        method: 'POST',
        body: JSON.stringify({ ...move, version }),
    });
}

export function castVote(
    matchId: number,
    decision: VoteDecision,
): Promise<MatchData> {
    return request(storeVote.url(matchId), {
        method: 'POST',
        body: JSON.stringify({ decision }),
    });
}

/** Fresh copy of the match (after a conflict or a reconnect). */
export function fetchMatch(matchId: number): Promise<MatchData> {
    return request(show.url(matchId));
}

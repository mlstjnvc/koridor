/** Mirrors app/Http/Resources/MatchResource.php and GameState::toArray(). */

export type Side = 'south' | 'west' | 'north' | 'east';

export type MatchStatus =
    | 'waiting'
    | 'playing'
    | 'awaiting_extension'
    | 'extended_turn'
    | 'finished';

export type MatchMode = 'online' | 'pass_and_play';

export type EndReason = 'won' | 'abandoned' | 'inactive';

export type VoteDecision = 'approve' | 'decline';

export type GameState = {
    players: Side[];
    pawns: Partial<Record<Side, string>>;
    walls: string[];
    walls_left: Partial<Record<Side, number>>;
    current: Side;
    status: 'playing' | 'finished';
    winner: Side | null;
    turn: number;
};

export type MatchPlayer = {
    side: Side;
    user: { id: number; name: string };
};

export type MatchData = {
    id: number;
    game_id: number;
    mode: MatchMode;
    status: MatchStatus;
    player_count: number;
    version: number;
    winner: Side | null;
    end_reason: EndReason | null;
    turn_seconds: number;
    turn_deadline_at: string | null;
    vote_deadline_at: string | null;
    /** Open extension vote (status awaiting_extension), else null. */
    extension: {
        side: Side;
        deadline: string | null;
        seconds: number;
        votes: { side: Side; decision: VoteDecision | null }[];
    } | null;
    players: MatchPlayer[];
    state: GameState | null;
    legal: { pawn: string[]; walls: string[] } | null;
    passed?: Side[];
    server_time: string;
};

export type MoveBody =
    | { type: 'pawn'; to: string }
    | { type: 'wall'; wall: string };

export type GameSummary = { name: string; slug: string };

/** app/Http/Resources/OpenMatchSummary.php */
export type OpenMatchSummary = {
    id: number;
    mode: MatchMode;
    status: MatchStatus;
    player_count: number;
    seats_taken: number;
    players: { side: Side; name: string }[];
    is_player: boolean;
    is_creator: boolean;
    can_join: boolean;
};

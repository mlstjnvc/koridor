/**
 * Server-clock helpers. Each payload carries `server_time` (ms precision); the
 * difference to our clock when it arrives is the offset we apply to every countdown,
 * so all players see the same remaining time whatever their device clock says.
 */

/** Milliseconds the server clock is ahead of the local clock. */
export function clockOffset(
    serverTimeIso: string,
    receivedAtMs: number,
): number {
    return Date.parse(serverTimeIso) - receivedAtMs;
}

/** Milliseconds left until `deadlineIso`, measured on the server clock. */
export function remainingMs(
    deadlineIso: string,
    localNowMs: number,
    offsetMs: number,
): number {
    return Math.max(0, Date.parse(deadlineIso) - (localNowMs + offsetMs));
}

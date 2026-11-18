/** The incoming snapshot if it is for the same match and strictly newer; otherwise null. */
export function newer<T extends { id: number; version: number }>(
    current: T,
    incoming: T,
): T | null {
    return incoming.id === current.id && incoming.version > current.version
        ? incoming
        : null;
}

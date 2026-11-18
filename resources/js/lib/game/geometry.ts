/**
 * Board geometry in SVG user units, and mapping taps to squares/walls.
 *
 * Squares use the server's notation: files a–i left→right, ranks 1–9 bottom→top.
 * Walls: anchor square + h|v (see app/Domain/Game/Wall.php). A horizontal wall
 * sits in the groove above its anchor row; a vertical one in the groove right of
 * its anchor column; both span two cells.
 */

export const CELL = 10;
export const GAP = 2.5;
export const STEP = CELL + GAP;
export const BOARD_SIZE = 9 * CELL + 8 * GAP;

/** Taps further than this outside the board are ignored. */
const TAP_MARGIN = STEP;

const FILES = 'abcdefghi';

export type Point = { x: number; y: number };
export type Rect = { x: number; y: number; width: number; height: number };

function parseSquare(square: string): { col: number; row: number } {
    return { col: FILES.indexOf(square[0]), row: Number(square.slice(1)) - 1 };
}

function squareName(col: number, row: number): string {
    return `${FILES[col]}${row + 1}`;
}

const clamp = (v: number, min: number, max: number) =>
    Math.min(max, Math.max(min, v));

function outside(x: number, y: number): boolean {
    return (
        x < -TAP_MARGIN ||
        y < -TAP_MARGIN ||
        x > BOARD_SIZE + TAP_MARGIN ||
        y > BOARD_SIZE + TAP_MARGIN
    );
}

/** Top-left corner of a square. */
export function squareOrigin(square: string): Point {
    const { col, row } = parseSquare(square);

    return { x: col * STEP, y: (8 - row) * STEP };
}

export function squareCenter(square: string): Point {
    const { x, y } = squareOrigin(square);

    return { x: x + CELL / 2, y: y + CELL / 2 };
}

export function wallRect(wall: string): Rect {
    const { col, row } = parseSquare(wall.slice(0, -1));
    const long = 2 * CELL + GAP;

    return wall.endsWith('h')
        ? { x: col * STEP, y: (8 - row) * STEP - GAP, width: long, height: GAP }
        : {
              x: col * STEP + CELL,
              y: (7 - row) * STEP,
              width: GAP,
              height: long,
          };
}

/** Nearest square to a tap (move mode), or null if the tap is well outside the board. */
export function squareAt(x: number, y: number): string | null {
    if (outside(x, y)) {
        return null;
    }

    const col = clamp(Math.round((x - CELL / 2) / STEP), 0, 8);
    const row = 8 - clamp(Math.round((y - CELL / 2) / STEP), 0, 8);

    return squareName(col, row);
}

/**
 * Wall for a tap (wall mode): the nearest groove intersection gives the anchor,
 * and whether the tap is more sideways or more up/down gives the orientation.
 */
export function wallAt(x: number, y: number): string | null {
    if (outside(x, y)) {
        return null;
    }

    // Intersection for anchor (c, r): x = c·STEP + CELL + GAP/2, y = (8 − r)·STEP − GAP/2
    const col = clamp(Math.round((x - CELL - GAP / 2) / STEP), 0, 7);
    const row = clamp(Math.round(8 - (y + GAP / 2) / STEP), 0, 7);
    const ix = col * STEP + CELL + GAP / 2;
    const iy = (8 - row) * STEP - GAP / 2;

    const orientation = Math.abs(x - ix) >= Math.abs(y - iy) ? 'h' : 'v';

    return `${squareName(col, row)}${orientation}`;
}

/** Same centre, other orientation. */
export function rotateWall(wall: string): string {
    return wall.slice(0, -1) + (wall.endsWith('h') ? 'v' : 'h');
}

export type ArrowKey = 'ArrowUp' | 'ArrowDown' | 'ArrowLeft' | 'ArrowRight';

/** Keyboard placement: move a wall one groove in the arrow's direction (clamped to a–h, 1–8). */
export function nudgeWall(wall: string, key: ArrowKey): string {
    const { col, row } = parseSquare(wall.slice(0, -1));
    const dc = key === 'ArrowLeft' ? -1 : key === 'ArrowRight' ? 1 : 0;
    const dr = key === 'ArrowDown' ? -1 : key === 'ArrowUp' ? 1 : 0;

    return `${squareName(clamp(col + dc, 0, 7), clamp(row + dr, 0, 7))}${wall.slice(-1)}`;
}

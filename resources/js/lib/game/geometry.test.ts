import { describe, expect, it } from 'vite-plus/test';
import {
    BOARD_SIZE,
    CELL,
    GAP,
    STEP,
    nudgeWall,
    rotateWall,
    squareAt,
    squareCenter,
    wallAt,
    wallRect,
} from './geometry';

const files = 'abcdefghi';
const allSquares = files
    .split('')
    .flatMap((f) => [1, 2, 3, 4, 5, 6, 7, 8, 9].map((r) => `${f}${r}`));
const allWalls = files
    .slice(0, 8)
    .split('')
    .flatMap((f) =>
        [1, 2, 3, 4, 5, 6, 7, 8].flatMap((r) => [`${f}${r}h`, `${f}${r}v`]),
    );

describe('board geometry', () => {
    it('lays out 9 cells and 8 grooves per side', () => {
        expect(BOARD_SIZE).toBe(9 * CELL + 8 * GAP);
    });

    it('puts a1 bottom-left and i9 top-right', () => {
        expect(squareCenter('a1')).toEqual({
            x: CELL / 2,
            y: BOARD_SIZE - CELL / 2,
        });
        expect(squareCenter('i9')).toEqual({
            x: BOARD_SIZE - CELL / 2,
            y: CELL / 2,
        });
    });

    it('places a horizontal wall in the groove above its anchor row, two cells wide', () => {
        const r = wallRect('a1h');
        expect(r).toEqual({
            x: 0,
            y: BOARD_SIZE - CELL - GAP,
            width: 2 * CELL + GAP,
            height: GAP,
        });
    });

    it('places a vertical wall in the groove right of its anchor column, two cells tall', () => {
        const r = wallRect('a1v');
        expect(r).toEqual({
            x: CELL,
            y: BOARD_SIZE - 2 * CELL - GAP,
            width: GAP,
            height: 2 * CELL + GAP,
        });
    });

    it('keeps every wall inside the board', () => {
        for (const w of allWalls) {
            const r = wallRect(w);
            expect(r.x).toBeGreaterThanOrEqual(0);
            expect(r.y).toBeGreaterThanOrEqual(0);
            expect(r.x + r.width).toBeLessThanOrEqual(BOARD_SIZE);
            expect(r.y + r.height).toBeLessThanOrEqual(BOARD_SIZE);
        }
    });
});

describe('tapping squares (move mode)', () => {
    it('maps every square centre back to the square', () => {
        for (const sq of allSquares) {
            const { x, y } = squareCenter(sq);
            expect(squareAt(x, y)).toBe(sq);
        }
    });

    it('tolerates taps near the edge of a cell or in a groove', () => {
        const { x, y } = squareCenter('e5');
        expect(squareAt(x + CELL / 2 + GAP * 0.4, y)).toBe('e5'); // in the groove, closer to e5
        expect(squareAt(x + CELL / 2 + GAP * 0.6, y)).toBe('f5'); // in the groove, closer to f5
        expect(squareAt(x, y - CELL / 2 - GAP * 0.4)).toBe('e5');
    });

    it('clamps taps on the padding outside the board to the nearest edge square', () => {
        expect(squareAt(-1, BOARD_SIZE + 1)).toBe('a1');
        expect(squareAt(BOARD_SIZE + 1, -1)).toBe('i9');
    });

    it('ignores taps far outside the board', () => {
        expect(squareAt(-20, 50)).toBeNull();
        expect(squareAt(50, BOARD_SIZE + 20)).toBeNull();
    });
});

describe('tapping walls (wall mode)', () => {
    it('maps a point along each wall back to that wall', () => {
        for (const w of allWalls) {
            const r = wallRect(w);
            const cx = r.x + r.width / 2;
            const cy = r.y + r.height / 2;
            // a quarter of the way along the wall, off the exact intersection
            const along = w.endsWith('h')
                ? { x: cx - CELL / 2, y: cy }
                : { x: cx, y: cy - CELL / 2 };
            expect(wallAt(along.x, along.y)).toBe(w);
        }
    });

    it('picks the orientation from the direction of the tap relative to the nearest intersection', () => {
        // intersection between e5/f5/e6/f6 is the anchor e5
        const { x, y } = squareCenter('e5');
        const ix = x + CELL / 2 + GAP / 2;
        const iy = y - CELL / 2 - GAP / 2;

        expect(wallAt(ix + 3, iy + 0.5)).toBe('e5h'); // mostly sideways → horizontal
        expect(wallAt(ix - 3, iy - 0.5)).toBe('e5h');
        expect(wallAt(ix + 0.5, iy + 3)).toBe('e5v'); // mostly up/down → vertical
        expect(wallAt(ix - 0.5, iy - 3)).toBe('e5v');
    });

    it('a tap in the middle of a cell picks one of the walls around it', () => {
        const { x, y } = squareCenter('e5');
        expect([
            'd5h',
            'e5h',
            'd4h',
            'e4h',
            'd5v',
            'e5v',
            'd4v',
            'e4v',
        ]).toContain(wallAt(x + 0.1, y + 0.2));
    });

    it('clamps to the outermost anchors near the board edge', () => {
        expect(wallAt(0, BOARD_SIZE)).toMatch(/^a1[hv]$/);
        expect(wallAt(BOARD_SIZE, 0)).toMatch(/^h8[hv]$/);
    });

    it('ignores taps far outside the board', () => {
        expect(wallAt(-20, -20)).toBeNull();
    });

    it('rotates a wall around its centre', () => {
        expect(rotateWall('e3h')).toBe('e3v');
        expect(rotateWall('e3v')).toBe('e3h');
    });
});

describe('step', () => {
    it('is one cell plus one groove', () => {
        expect(STEP).toBe(CELL + GAP);
    });
});

describe('nudging a wall with the keyboard', () => {
    it('moves the anchor one groove in the arrow direction, keeping the orientation', () => {
        expect(nudgeWall('e5h', 'ArrowUp')).toBe('e6h');
        expect(nudgeWall('e5h', 'ArrowDown')).toBe('e4h');
        expect(nudgeWall('e5v', 'ArrowLeft')).toBe('d5v');
        expect(nudgeWall('e5v', 'ArrowRight')).toBe('f5v');
    });

    it('stops at the outermost anchors (a–h, 1–8)', () => {
        expect(nudgeWall('a1h', 'ArrowLeft')).toBe('a1h');
        expect(nudgeWall('a1h', 'ArrowDown')).toBe('a1h');
        expect(nudgeWall('h8v', 'ArrowRight')).toBe('h8v');
        expect(nudgeWall('h8v', 'ArrowUp')).toBe('h8v');
    });
});

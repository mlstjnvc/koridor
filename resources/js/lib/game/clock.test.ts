import { describe, expect, it } from 'vite-plus/test';
import { clockOffset, remainingMs } from './clock';

describe('clock offset', () => {
    it('is how far the server clock is ahead of ours', () => {
        const server = '2026-11-18T12:00:10.000+00:00';
        expect(
            clockOffset(server, Date.parse('2026-11-18T12:00:07.500Z')),
        ).toBe(2500);
        expect(
            clockOffset(server, Date.parse('2026-11-18T12:00:11.000Z')),
        ).toBe(-1000);
    });
});

describe('remaining time', () => {
    const deadline = '2026-11-18T12:00:30+00:00';

    it('counts down against the server clock, not the local one', () => {
        // our clock is 3 s behind the server (offset +3000): local 12:00:17 = server 12:00:20
        expect(
            remainingMs(deadline, Date.parse('2026-11-18T12:00:17Z'), 3000),
        ).toBe(10_000);
    });

    it('two clients with different clocks agree once offsets are applied', () => {
        const serverNow = Date.parse('2026-11-18T12:00:12Z');
        const fast = remainingMs(deadline, serverNow + 4000, -4000); // local clock 4 s ahead
        const slow = remainingMs(deadline, serverNow - 9000, 9000); // local clock 9 s behind
        expect(fast).toBe(18_000);
        expect(slow).toBe(18_000);
    });

    it('never goes below zero', () => {
        expect(
            remainingMs(deadline, Date.parse('2026-11-18T12:01:00Z'), 0),
        ).toBe(0);
    });
});

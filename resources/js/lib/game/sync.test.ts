import { describe, expect, it } from 'vite-plus/test';
import { newer } from './sync';

const at = (version: number) => ({ version, id: 1 });

describe('newer', () => {
    it('accepts a higher version', () => {
        expect(newer(at(3), at(4))).toEqual(at(4));
    });

    it('ignores the same version (e.g. the echo of our own move)', () => {
        expect(newer(at(4), at(4))).toBeNull();
    });

    it('ignores an older version that arrives late', () => {
        expect(newer(at(5), at(4))).toBeNull();
    });

    it('ignores updates for a different match', () => {
        expect(newer(at(1), { version: 9, id: 2 })).toBeNull();
    });
});

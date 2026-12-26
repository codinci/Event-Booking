import { describe, expect, it } from 'vite-plus/test';
import { createRepeatFilter } from './qrScanner';

describe('createRepeatFilter', () => {
    it('lets a code through once while it stays in view', () => {
        let time = 0;
        const isNew = createRepeatFilter(3000, () => time);

        expect(isNew('a')).toBe(true);
        time = 2000;
        expect(isNew('a')).toBe(false);
        // Still in view at 4s: the quiet period counts from the last sighting.
        time = 4000;
        expect(isNew('a')).toBe(false);
        time = 7001;
        expect(isNew('a')).toBe(true);
    });

    it('accepts a different code straight away', () => {
        const isNew = createRepeatFilter(3000, () => 0);

        expect(isNew('a')).toBe(true);
        expect(isNew('b')).toBe(true);
    });
});

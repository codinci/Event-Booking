import { describe, expect, it } from 'vite-plus/test';
import { axisTicks } from './chart';

describe('axisTicks', () => {
    it('uses round steps and always covers the largest value', () => {
        expect(axisTicks(7300)).toEqual([0, 2000, 4000, 6000, 8000]);
        expect(axisTicks(4)).toEqual([0, 1, 2, 3, 4]);

        for (const value of [1, 3, 17, 99, 101, 2499, 250000]) {
            expect(axisTicks(value).at(-1)).toBeGreaterThanOrEqual(value);
        }
    });

    it('still draws an axis when there is no data', () => {
        expect(axisTicks(0)).toEqual([0, 1]);
    });
});

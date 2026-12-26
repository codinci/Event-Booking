import { expect, test } from 'vite-plus/test';
import { formatCents, largestWithdrawal, withdrawalProblem } from './money';

const limits = { available: 80_050, minimum: 1_000, maximum: 25_000_000 };

test('cents are formatted without losing the odd ones', () => {
    expect(formatCents(80_000)).toContain('800.00');
    expect(formatCents(105)).toContain('1.05');
});

test('a whole amount within the balance can be withdrawn', () => {
    expect(withdrawalProblem('800', limits)).toBeNull();
    expect(withdrawalProblem(800, limits)).toBeNull();
    expect(withdrawalProblem(' 10 ', limits)).toBeNull();
});

test('cents, blanks and negative amounts are refused', () => {
    for (const typed of ['', '10.50', '-10', '1e3', 'abc']) {
        expect(withdrawalProblem(typed, limits)).toContain('whole shillings');
    }
});

test('the limits and the balance are enforced', () => {
    expect(withdrawalProblem('9', limits)).toContain('smallest');
    expect(withdrawalProblem('801', limits)).toContain('available balance');
    expect(withdrawalProblem('250001', limits)).toContain('largest');
});

test('withdrawing everything leaves the cents M-PESA cannot pay', () => {
    expect(largestWithdrawal(limits)).toBe(800);
    expect(largestWithdrawal({ ...limits, available: 99_000_000 })).toBe(
        250_000,
    );
});

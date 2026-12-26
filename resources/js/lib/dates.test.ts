import { expect, test } from 'vite-plus/test';
import { fromLocalInput, toLocalInput } from './dates';

test('a time typed into a form comes back as the same time', () => {
    const sent = fromLocalInput('2027-03-01T18:00');

    expect(sent).toBe(new Date(2027, 2, 1, 18, 0).toISOString());
    expect(toLocalInput(new Date(sent))).toBe('2027-03-01T18:00');
});

test('an unchanged time keeps its seconds', () => {
    const original = '2027-03-01T15:00:42.000Z';

    expect(fromLocalInput(toLocalInput(new Date(original)), original)).toBe(original);
});

test('an unfinished time is left for the server to reject', () => {
    expect(fromLocalInput('')).toBe('');
});

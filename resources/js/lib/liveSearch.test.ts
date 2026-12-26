import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { createLiveSearch } from './liveSearch';

let shown: string;
let sent: { term: string; cancelled: boolean; finish: () => void }[];

const start = () =>
    createLiveSearch({
        current: () => shown,
        send: (term, finish) => {
            const request = { term, cancelled: false, finish };
            sent.push(request);

            // Inertia reports a cancelled visit as finished too.
            return () => {
                request.cancelled = true;
                finish();
            };
        },
    });

const terms = () => sent.map((request) => request.term);

beforeEach(() => {
    vi.useFakeTimers();
    shown = '';
    sent = [];
});

afterEach(() => {
    vi.useRealTimers();
});

test('typing sends one request, 200 ms after the last keystroke', () => {
    const { search } = start();

    for (const input of ['j', 'ja', 'jaz', 'jazz']) {
        search(input);
        vi.advanceTimersByTime(150);
    }

    vi.advanceTimersByTime(49);
    expect(terms()).toEqual([]);

    vi.advanceTimersByTime(1);
    expect(terms()).toEqual(['jazz']);
});

test('typing over a pending search cancels it at once', () => {
    const { search, searchNow } = start();

    searchNow('jazz');
    search('jazzy');
    expect(sent[0].cancelled).toBe(true);

    vi.advanceTimersByTime(200);
    expect(terms()).toEqual(['jazz', 'jazzy']);
    expect(sent[1].cancelled).toBe(false);
});

test('a late finish of an old request does not forget the new one', () => {
    const { searchNow } = start();

    searchNow('jazz');
    searchNow('jazzy');
    sent[0].finish();
    searchNow('jazzy');

    expect(terms()).toEqual(['jazz', 'jazzy']);
});

test('a term that is pending or shown is not requested again', () => {
    const { search, searchNow } = start();

    searchNow('jazz');
    search('jazz ');
    searchNow('jazz');
    vi.runAllTimers();
    expect(terms()).toEqual(['jazz']);
    expect(sent[0].cancelled).toBe(false);

    shown = 'jazz';
    sent[0].finish();
    search(' jazz');
    vi.runAllTimers();
    expect(terms()).toEqual(['jazz']);
});

test('going back to the shown term cancels the pending search', () => {
    const { search, searchNow } = start();

    searchNow('jazz');
    search('');
    vi.runAllTimers();

    expect(terms()).toEqual(['jazz']);
    expect(sent[0].cancelled).toBe(true);
});

test('results applied while waiting are replaced by the typed term', () => {
    const { search, searchNow } = start();

    searchNow('jazz');
    search('');
    // Too late to cancel: the page moves on to the old term anyway.
    shown = 'jazz';
    vi.runAllTimers();

    expect(terms()).toEqual(['jazz', '']);
});

test('a failed search can be tried again', () => {
    const { searchNow } = start();

    searchNow('jazz');
    sent[0].finish();
    searchNow('jazz');

    expect(terms()).toEqual(['jazz', 'jazz']);
});

test('submitting skips the wait and leaving the page drops it', () => {
    const { search, searchNow, stop } = start();

    search('jazz');
    searchNow('jazz');
    vi.runAllTimers();
    expect(terms()).toEqual(['jazz']);

    search('rock');
    stop();
    vi.runAllTimers();
    expect(terms()).toEqual(['jazz']);
});

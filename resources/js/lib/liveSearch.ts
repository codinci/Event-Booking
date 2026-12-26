interface LiveSearchOptions {
    /** The term whose results are on the page right now. */
    current: () => string;
    /**
     * Starts a request and returns a function that cancels it. Calls `finish`
     * once the request ends, however it ends.
     */
    send: (term: string, finish: () => void) => () => void;
    delay?: number;
}

/**
 * Searches as the user types. At most one request is wanted at a time: a term
 * that is already shown or on its way is not requested again, and a request for
 * a term that has been typed over is cancelled so its results never appear.
 */
export function createLiveSearch({
    current,
    send,
    delay = 200,
}: LiveSearchOptions) {
    let timer: ReturnType<typeof setTimeout> | undefined;
    let pending: { term: string; cancel?: () => void } | undefined;

    const cancelPending = () => {
        const cancel = pending?.cancel;
        pending = undefined;
        cancel?.();
    };

    /** Searches straight away, for example when the form is submitted. */
    const searchNow = (input: string) => {
        clearTimeout(timer);
        const term = input.trim();

        if (pending?.term === term) {
            return;
        }

        cancelPending();

        if (term === current()) {
            return;
        }

        const started: typeof pending = { term };
        pending = started;
        started.cancel = send(term, () => {
            if (pending === started) {
                pending = undefined;
            }
        });
    };

    /** Searches once typing pauses. */
    const search = (input: string) => {
        clearTimeout(timer);

        if (pending?.term === input.trim()) {
            return;
        }

        cancelPending();
        // The shown term is compared when the timer fires, not here, because a
        // response that is already being applied can no longer be cancelled.
        timer = setTimeout(() => searchNow(input), delay);
    };

    /** Forgets a search that has not been sent yet. */
    const stop = () => clearTimeout(timer);

    return { search, searchNow, stop };
}

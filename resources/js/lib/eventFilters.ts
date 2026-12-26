export type EventFilters = {
    search: string;
    category: string;
    location: string;
    from: string;
    to: string;
    min_price: string;
    max_price: string;
};

export const NO_FILTERS: EventFilters = {
    search: '',
    category: '',
    location: '',
    from: '',
    to: '',
    min_price: '',
    max_price: '',
};

/** Only the filters in use, trimmed, for a short shareable URL. */
export const activeFilters = (filters: EventFilters): Partial<EventFilters> =>
    Object.fromEntries(
        Object.entries(filters)
            // Number inputs give numbers, and an empty one gives "".
            .map(([key, value]) => [key, String(value ?? '').trim()])
            .filter(([, value]) => value !== ''),
    );

/** One string for a set of filters, so two sets can be compared. */
export const filterKey = (filters: EventFilters): string =>
    new URLSearchParams(activeFilters(filters)).toString();

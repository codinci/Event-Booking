import { describe, expect, it } from 'vite-plus/test';
import { activeFilters, filterKey, NO_FILTERS } from './eventFilters';

describe('event filters', () => {
    it('leaves empty and blank filters out of the URL', () => {
        expect(activeFilters({ ...NO_FILTERS, search: '  jazz ', location: '  ' })).toEqual({ search: 'jazz' });
        expect(filterKey(NO_FILTERS)).toBe('');
    });

    it('treats typed numbers and URL strings as the same filter', () => {
        const typed = { ...NO_FILTERS, max_price: 500 as unknown as string };

        expect(filterKey(typed)).toBe(filterKey({ ...NO_FILTERS, max_price: '500' }));
    });
});

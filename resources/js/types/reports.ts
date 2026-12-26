/** Where collected money is, in cents. Everything after `gross` adds up to it. */
export type LedgerTotals = {
    payments: number;
    gross: number;
    organizer: number;
    platform_fee: number;
    refund_pending: number;
    refunded: number;
    rounding: number;
    retained: number;
    held: number;
};

export type Paginated<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type ReportDates = {
    from: string | null;
    to: string | null;
};

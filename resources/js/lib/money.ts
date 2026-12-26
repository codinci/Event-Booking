const kes = new Intl.NumberFormat('en-KE', {
    style: 'currency',
    currency: 'KES',
});

/** Amounts from the server are whole cents. */
export const formatCents = (cents: number) => kes.format(cents / 100);

/** Ticket prices, which arrive as shillings with decimals. */
export const formatPrice = (shillings: string | number) =>
    Number(shillings) === 0 ? 'Free' : kes.format(Number(shillings));

/** For totals, where "Free" would read oddly. */
export const formatShillings = (shillings: string | number) =>
    kes.format(Number(shillings));

export type WithdrawalLimits = {
    available: number;
    minimum: number;
    maximum: number;
};

/**
 * Why this amount (in shillings, as typed) can't be withdrawn, or null when it
 * can. The server checks again; this only saves a round trip.
 */
export const withdrawalProblem = (
    typed: string | number,
    { available, minimum, maximum }: WithdrawalLimits,
): string | null => {
    const text = String(typed).trim();

    if (!/^\d+$/.test(text)) {
        return 'Enter whole shillings, without cents.';
    }

    const cents = Number(text) * 100;

    if (cents < minimum) {
        return `The smallest withdrawal is ${formatCents(minimum)}.`;
    }

    if (cents > maximum) {
        return `The largest withdrawal is ${formatCents(maximum)}.`;
    }

    return cents > available ? 'That is more than your available balance.' : null;
};

/** The most that can be withdrawn at once, in shillings. */
export const largestWithdrawal = ({ available, maximum }: WithdrawalLimits) =>
    Math.floor(Math.min(available, maximum) / 100);

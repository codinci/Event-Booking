// Creating an Intl formatter is slow, so everything shares these.
const day = new Intl.DateTimeFormat('en-KE', { dateStyle: 'medium' });
const fullDay = new Intl.DateTimeFormat('en-KE', { dateStyle: 'full' });
const time = new Intl.DateTimeFormat('en-KE', { timeStyle: 'short' });
const minute = new Intl.DateTimeFormat('en-KE', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

export const formatDay = (date: string) => day.format(new Date(date));
export const formatFullDay = (date: string) => fullDay.format(new Date(date));
export const formatTime = (date: string) => time.format(new Date(date));
export const formatMinute = (date: string) => minute.format(new Date(date));

/** For a datetime-local field, which always works in the browser's own time zone. */
export const toLocalInput = (date: Date) => {
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
};

/**
 * What to send for a datetime-local field: the exact moment, so the server can't
 * take it for UTC. The field has no seconds, so an unchanged value keeps its own.
 */
export const fromLocalInput = (value: string, original?: string) => {
    if (original && toLocalInput(new Date(original)) === value) {
        return original;
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? value : date.toISOString();
};

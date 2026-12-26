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

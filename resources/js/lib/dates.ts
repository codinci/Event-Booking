const day = new Intl.DateTimeFormat('en-KE', { dateStyle: 'medium' });
const minute = new Intl.DateTimeFormat('en-KE', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

export const formatDay = (date: string) => day.format(new Date(date));
export const formatMinute = (date: string) => minute.format(new Date(date));

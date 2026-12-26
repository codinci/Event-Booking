export type DemoState = {
    /** The visitor has their own private copy of the data. */
    active: boolean;
    role: 'attendee' | 'organizer' | 'admin' | null;
    minutes: number;
};

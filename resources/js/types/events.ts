export type EventCardData = {
    id: number;
    title: string;
    description: string | null;
    category: string | null;
    venue: string | null;
    location: string | null;
    image_url: string | null;
    starts_at: string;
    ends_at: string;
    ticket_types: {
        id: number;
        name: string;
        price: string | number;
        available_quantity: number;
    }[];
};

export type Option = { value: string; label: string };

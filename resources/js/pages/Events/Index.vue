<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import TopBar from '@/components/TopBar.vue';
import { eventCardImage } from '@/lib/eventImage';
import { index as eventsIndex } from '@/routes/events';

interface TicketType {
    id: number;
    name: string;
    price: string | number;
    available_quantity: number;
}

interface Event {
    id: number;
    title: string;
    description: string | null;
    venue: string | null;
    location: string | null;
    image_url: string | null;
    starts_at: string;
    ends_at: string;
    ticket_types: TicketType[];
}

const props = defineProps<{
    events: {
        data: Event[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { search: string };
}>();

const search = ref(props.filters.search);
let searchTimer: ReturnType<typeof setTimeout> | undefined;

// Leaving "page" out of the URL sends every new search back to the first page.
const applySearch = () => {
    clearTimeout(searchTimer);
    const query = search.value.trim();

    if (query === props.filters.search) {
        // Drop any slower request for a term that has since been typed over.
        router.cancelAll();

        return;
    }

    router.get(
        eventsIndex.url({ query: query ? { search: query } : {} }),
        {},
        {
            only: ['events', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
};

const queueSearch = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applySearch, 300);
};

const clearSearch = () => {
    search.value = '';
    applySearch();
};

onBeforeUnmount(() => clearTimeout(searchTimer));

const hasTickets = (event: Event) =>
    event.ticket_types.some((ticket) => ticket.available_quantity > 0);

const lowestPrice = (event: Event) => {
    const prices = event.ticket_types.map((ticket) => Number(ticket.price));

    return prices.length ? Math.min(...prices) : null;
};

// Creating an Intl formatter is slow, so every card shares these two.
const dateFormatter = new Intl.DateTimeFormat('en-KE', {
    dateStyle: 'medium',
    timeStyle: 'short',
});
const priceFormatter = new Intl.NumberFormat('en-KE', {
    style: 'currency',
    currency: 'KES',
});

const formatDate = (date: string) => dateFormatter.format(new Date(date));

const formatPrice = (price: number) => priceFormatter.format(price);

// The first row on the widest layout; later cards load as they are scrolled to.
const FIRST_ROW = 3;
</script>

<template>
    <div class="min-h-screen bg-surface text-foreground">
        <TopBar />

        <!-- Hero (solid coral in both themes so white text stays readable) -->
        <section class="bg-[#e9784f] px-4 py-16 text-white">
            <div class="mx-auto max-w-6xl">
                <p class="mb-2 text-sm font-semibold uppercase tracking-wider">
                    Discover events
                </p>

                <h1 class="text-4xl font-bold sm:text-5xl">
                    Find your next event
                </h1>

                <p class="mt-4 max-w-2xl text-white/85">
                    Browse upcoming events and reserve your tickets online.
                </p>
            </div>
        </section>

        <main class="mx-auto max-w-6xl px-4 py-8">
            <form
                role="search"
                class="mb-8"
                @submit.prevent="applySearch"
            >
                <label for="event-search" class="sr-only">
                    Search events by title, venue or location
                </label>
                <input
                    id="event-search"
                    v-model="search"
                    type="search"
                    name="search"
                    maxlength="100"
                    placeholder="Search by event, venue or location..."
                    @input="queueSearch"
                    class="w-full rounded-lg border border-line bg-card px-4 py-3 text-foreground outline-none placeholder:text-muted-foreground focus:border-brand focus:ring-2 focus:ring-brand/30"
                />
            </form>

            <p role="status" class="sr-only">
                {{ events.total }}
                {{ events.total === 1 ? 'event' : 'events' }} found, page
                {{ events.current_page }} of {{ events.last_page }}
            </p>

            <div
                v-if="events.data.length"
                class="grid gap-6 md:grid-cols-2 lg:grid-cols-3"
            >
                <article
                    v-for="(event, index) in events.data"
                    :key="event.id"
                    class="overflow-hidden rounded-xl border border-line bg-card shadow-sm"
                >
                    <div class="h-3 bg-brand" />

                    <div class="p-6">
                        <!-- Event Image -->
                        <div class="mb-5 overflow-hidden rounded-lg">
                            <!-- Loading hints come before the source so that
                                 they apply when the browser picks a file. -->
                            <img
                                v-if="event.image_url"
                                :loading="index < FIRST_ROW ? 'eager' : 'lazy'"
                                :fetchpriority="index === 0 ? 'high' : 'auto'"
                                decoding="async"
                                width="640"
                                height="384"
                                v-bind="eventCardImage(event.image_url)"
                                :alt="event.title"
                                class="h-48 w-full object-cover transition duration-300 hover:scale-105"
                            />

                            <div
                                v-else
                                class="flex h-48 w-full items-center justify-center rounded-lg bg-brand/10 text-sm text-brand"
                            >
                                No image available
                            </div>
                        </div>

                        <h2 class="text-xl font-bold text-foreground">
                            {{ event.title }}
                        </h2>

                        <p
                            v-if="event.venue || event.location"
                            class="mt-2 text-sm text-muted-foreground"
                        >
                            {{
                                [event.venue, event.location]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </p>

                        <p class="mt-2 text-sm text-muted-foreground">
                            {{ formatDate(event.starts_at) }}
                        </p>

                        <p
                            v-if="event.description"
                            class="mt-4 line-clamp-3 text-sm text-muted-foreground"
                        >
                            {{ event.description }}
                        </p>

                        <div
                            class="mt-6 flex items-center justify-between gap-4"
                        >
                            <div>
                                <p class="text-xs text-muted-foreground">
                                    Starting from
                                </p>

                                <p
                                    v-if="lowestPrice(event) !== null"
                                    class="font-semibold text-brand"
                                >
                                    {{ formatPrice(lowestPrice(event)!) }}
                                </p>

                                <p
                                    v-else
                                    class="text-sm text-muted-foreground"
                                >
                                    No tickets
                                </p>
                            </div>

                            <span
                                v-if="!hasTickets(event)"
                                class="rounded-full bg-muted px-3 py-1 text-xs font-medium text-muted-foreground"
                            >
                                Sold out
                            </span>

                            <Link
                                :href="`/events/${event.id}`"
                                class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-hover"
                            >
                                View event
                            </Link>
                        </div>
                    </div>
                </article>
            </div>

            <div
                v-else
                class="rounded-xl border border-dashed border-line bg-card px-6 py-16 text-center"
            >
                <h2 class="text-xl font-semibold text-foreground">
                    {{
                        filters.search
                            ? 'No events found'
                            : 'No upcoming events'
                    }}
                </h2>

                <template v-if="filters.search">
                    <p class="mt-2 text-muted-foreground">
                        Nothing matches “{{ filters.search }}”. Try a different
                        search term.
                    </p>

                    <button
                        type="button"
                        class="mt-4 font-semibold text-brand hover:underline"
                        @click="clearSearch"
                    >
                        Clear search
                    </button>
                </template>

                <p v-else class="mt-2 text-muted-foreground">
                    Check back soon for new events.
                </p>
            </div>

            <nav
                v-if="events.last_page > 1"
                aria-label="Event pages"
                class="mt-8 flex items-center justify-center gap-4"
            >
                <Link
                    v-if="events.prev_page_url"
                    :href="events.prev_page_url"
                    rel="prev"
                    class="rounded-lg border border-line px-4 py-2 text-sm font-semibold hover:bg-hover"
                >
                    Previous
                </Link>
                <span class="text-sm text-muted-foreground">
                    Page {{ events.current_page }} of {{ events.last_page }}
                </span>
                <Link
                    v-if="events.next_page_url"
                    :href="events.next_page_url"
                    rel="next"
                    class="rounded-lg border border-line px-4 py-2 text-sm font-semibold hover:bg-hover"
                >
                    Next
                </Link>
            </nav>
        </main>
    </div>
</template>

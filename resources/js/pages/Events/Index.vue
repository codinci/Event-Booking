<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { SlidersHorizontal } from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import EventCard from '@/components/EventCard.vue';
import TopBar from '@/components/TopBar.vue';
import { activeFilters, filterKey, NO_FILTERS } from '@/lib/eventFilters';
import type { EventFilters } from '@/lib/eventFilters';
import { createLiveSearch } from '@/lib/liveSearch';
import { index as eventsIndex } from '@/routes/events';
import type { EventCardData, Option } from '@/types/events';

const props = defineProps<{
    events: {
        data: EventCardData[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: EventFilters;
    categories: Option[];
}>();

const form = reactive({ ...props.filters });
const loading = ref(false);

// Compares whole sets of filters, so typing, choosing and clearing all share
// one request at a time.
const liveSearch = createLiveSearch({
    current: () => filterKey(props.filters),
    send: (_key, finish) => {
        let cancel: (() => void) | undefined;
        loading.value = true;

        // Leaving "page" out of the URL sends every new search to page one.
        router.get(
            eventsIndex.url({ query: activeFilters(form) }),
            {},
            {
                only: ['events', 'filters'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onCancelToken: (token) => (cancel = token.cancel),
                onFinish: () => {
                    loading.value = false;
                    finish();
                },
            },
        );

        return () => cancel?.();
    },
});
const typing = () => liveSearch.search(filterKey(form));
const apply = () => liveSearch.searchNow(filterKey(form));
const clear = () => {
    Object.assign(form, NO_FILTERS);
    apply();
};

onBeforeUnmount(liveSearch.stop);

const extraCount = computed(() => Object.keys(activeFilters({ ...props.filters, search: '' })).length);
const showFilters = ref(extraCount.value > 0);
const hasFilters = computed(() => filterKey(props.filters) !== '');

// The first row on the widest layout; later cards load as they are scrolled to.
const FIRST_ROW = 3;
const inputClass = 'w-full rounded-lg border border-line bg-card px-3 py-2.5 text-foreground placeholder:text-muted-foreground';
</script>

<template>
    <Head title="Events" />
    <div class="min-h-screen bg-surface text-foreground">
        <TopBar />

        <section class="bg-brand px-4 py-10 text-brand-foreground sm:py-12">
            <div class="mx-auto max-w-6xl">
                <h1 class="text-4xl font-bold sm:text-5xl">
                    Find your next event
                </h1>

                <p class="mt-3 max-w-2xl">
                    Browse upcoming events and reserve your tickets online.
                </p>
            </div>
        </section>

        <main id="content" class="mx-auto max-w-6xl px-4 py-8">
            <form role="search" class="mb-8 space-y-3" @submit.prevent="apply">
                <div class="flex gap-3">
                    <label for="event-search" class="sr-only">
                        Search events by title, venue or location
                    </label>
                    <input
                        id="event-search"
                        v-model="form.search"
                        type="search"
                        name="search"
                        maxlength="100"
                        placeholder="Search by event, venue or location..."
                        :class="inputClass"
                        @input="typing"
                    />
                    <button
                        type="button"
                        class="flex shrink-0 items-center gap-2 rounded-lg border border-line bg-card px-4 font-semibold transition hover:bg-hover"
                        :aria-expanded="showFilters"
                        aria-controls="event-filters"
                        @click="showFilters = !showFilters"
                    >
                        <SlidersHorizontal class="size-4" aria-hidden="true" />
                        <span class="max-sm:sr-only">Filters</span>
                        <span v-if="extraCount" class="rounded-full bg-brand px-2 text-xs leading-5 text-brand-foreground">
                            {{ extraCount }}<span class="sr-only"> in use</span>
                        </span>
                    </button>
                </div>

                <div
                    v-show="showFilters"
                    id="event-filters"
                    class="grid gap-4 rounded-xl border border-line bg-card p-4 sm:grid-cols-2 lg:grid-cols-3"
                >
                    <label class="grid gap-1 text-sm font-medium">
                        Category
                        <select v-model="form.category" :class="inputClass" @change="apply">
                            <option value="">Any category</option>
                            <option v-for="category in categories" :key="category.value" :value="category.value">
                                {{ category.label }}
                            </option>
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm font-medium">
                        Location
                        <input v-model="form.location" type="text" maxlength="100" placeholder="e.g. Westlands" :class="inputClass" @input="typing" />
                    </label>
                    <fieldset class="grid grid-cols-2 gap-2">
                        <legend class="mb-1 text-sm font-medium">Price (KES)</legend>
                        <input v-model="form.min_price" type="number" min="0" inputmode="numeric" placeholder="Lowest" aria-label="Lowest price" :class="inputClass" @input="typing" />
                        <input v-model="form.max_price" type="number" min="0" inputmode="numeric" placeholder="Highest" aria-label="Highest price" :class="inputClass" @input="typing" />
                    </fieldset>
                    <label class="grid gap-1 text-sm font-medium">
                        From
                        <input v-model="form.from" type="date" :max="form.to || undefined" :class="inputClass" @change="apply" />
                    </label>
                    <label class="grid gap-1 text-sm font-medium">
                        Until
                        <input v-model="form.to" type="date" :min="form.from || undefined" :class="inputClass" @change="apply" />
                    </label>
                    <button
                        v-if="hasFilters"
                        type="button"
                        class="self-end justify-self-start rounded-lg px-3 py-2.5 text-sm font-semibold text-brand-strong hover:underline"
                        @click="clear"
                    >
                        Clear all
                    </button>
                </div>
            </form>

            <p role="status" class="mb-4 text-sm text-muted-foreground">
                <template v-if="loading">Searching…</template>
                <template v-else>
                    {{ events.total }}
                    {{ events.total === 1 ? 'event' : 'events' }}<template v-if="events.last_page > 1">, page {{ events.current_page }} of {{ events.last_page }}</template>
                </template>
            </p>

            <div
                v-if="events.data.length"
                class="grid gap-6 transition-opacity md:grid-cols-2 lg:grid-cols-3"
                :class="{ 'opacity-50': loading }"
                :aria-busy="loading"
            >
                <EventCard
                    v-for="(event, index) in events.data"
                    :key="event.id"
                    :event="event"
                    :eager="index < FIRST_ROW"
                    :priority="index === 0"
                />
            </div>

            <div
                v-else
                class="rounded-xl border border-dashed border-line bg-card px-6 py-16 text-center"
            >
                <h2 class="text-xl font-semibold text-foreground">
                    {{ hasFilters ? 'No events found' : 'No upcoming events' }}
                </h2>

                <template v-if="hasFilters">
                    <p class="mt-2 text-muted-foreground">
                        Nothing matches<template v-if="filters.search"> “{{ filters.search }}”</template><template v-if="extraCount"> with these filters</template>.
                    </p>

                    <button
                        type="button"
                        class="mt-4 font-semibold text-brand-strong hover:underline"
                        @click="clear"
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

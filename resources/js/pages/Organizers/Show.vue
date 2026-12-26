<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import EventCard from '@/components/EventCard.vue';
import PageLinks from '@/components/PageLinks.vue';
import TopBar from '@/components/TopBar.vue';
import type { EventCardData } from '@/types/events';
import type { Paginated } from '@/types/reports';

defineProps<{
    organizer: { name: string; bio: string | null; since: string; past_events: number };
    events: Paginated<EventCardData>;
}>();
</script>

<template>
    <Head :title="organizer.name" />
    <div class="min-h-screen bg-surface text-foreground">
        <TopBar />
        <main id="content" class="mx-auto max-w-6xl space-y-10 px-4 py-10">
            <header class="max-w-3xl">
                <p class="text-sm font-semibold tracking-wide text-brand-strong uppercase">Organizer</p>
                <h1 class="mt-1 text-4xl font-bold">{{ organizer.name }}</h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    On Gather since {{ new Date(organizer.since).getFullYear() }}
                    <template v-if="organizer.past_events"> · {{ organizer.past_events }} past {{ organizer.past_events === 1 ? 'event' : 'events' }}</template>
                </p>
                <p v-if="organizer.bio" class="mt-5 leading-7 whitespace-pre-line text-foreground">{{ organizer.bio }}</p>
            </header>
            <section aria-labelledby="upcoming">
                <h2 id="upcoming" class="text-2xl font-bold">Upcoming events</h2>
                <div v-if="events.data.length" class="mt-5 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                    <EventCard v-for="event in events.data" :key="event.id" :event="event" heading="h3" />
                </div>
                <p v-else class="mt-4 text-muted-foreground">Nothing coming up right now.</p>
                <PageLinks class="mt-8" label="Event pages" :pages="events" />
            </section>
        </main>
    </div>
</template>

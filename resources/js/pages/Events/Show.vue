<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CalendarDays, Clock, MapPin } from '@lucide/vue';
import { computed } from 'vue';
import EventGallery from '@/components/EventGallery.vue';
import TopBar from '@/components/TopBar.vue';
import { formatFullDay, formatTime } from '@/lib/dates';
import { eventCardImage } from '@/lib/eventImage';
import { formatPrice } from '@/lib/money';
import type { EventCardData } from '@/types/events';

const props = defineProps<{
    event: EventCardData & {
        venue_details: string | null;
        gallery_urls: string[];
        organizer: { name: string; bio: string | null; url: string };
    };
    acceptsBookings: boolean;
    existingBooking: {
        id: number;
        reference: string;
        status: string;
    } | null;
}>();

const availableTickets = computed(() =>
    props.event.ticket_types.reduce(
        (total, ticket) => total + ticket.available_quantity,
        0,
    ),
);
const hasTickets = computed(() => availableTickets.value > 0);
const cardClass = 'rounded-xl border border-line bg-card p-6 shadow-sm';
</script>

<template>
    <Head :title="event.title" />
    <TopBar />

    <div class="min-h-screen bg-surface text-foreground">
        <header class="bg-brand px-4 py-8 text-brand-foreground">
            <div class="mx-auto max-w-5xl">
                <Link href="/events" class="text-sm underline-offset-4 hover:underline">
                    ← Back to events
                </Link>
                <p v-if="event.category" class="mt-5 text-sm font-semibold tracking-wide uppercase">{{ event.category }}</p>
                <h1 class="mt-1 text-3xl font-bold sm:text-5xl">
                    {{ event.title }}
                </h1>
            </div>
        </header>

        <main id="content" class="mx-auto max-w-5xl px-4 py-8">
            <div class="grid gap-8 lg:grid-cols-3">
                <!-- First, so it isn't below everything else on a phone. -->
                <aside class="lg:col-start-3 lg:row-start-1">
                    <div class="lg:sticky lg:top-6" :class="cardClass">
                        <h2 class="text-xl font-bold text-foreground">Ready to attend?</h2>

                        <div
                            v-if="existingBooking"
                            class="mt-4 rounded-lg border border-line bg-muted px-4 py-3 text-sm"
                            role="status"
                        >
                            <p class="font-semibold text-foreground">You already booked this event.</p>
                            <p class="mt-1 text-muted-foreground">
                                Booking reference
                                <span class="font-mono font-semibold text-foreground">{{ existingBooking.reference }}</span>
                            </p>
                            <Link
                                :href="`/bookings/${existingBooking.id}`"
                                class="mt-3 block w-full rounded-lg bg-brand px-4 py-3 text-center font-semibold text-brand-foreground transition hover:bg-brand-hover"
                            >
                                View your booking
                            </Link>
                        </div>

                        <template v-else-if="acceptsBookings && hasTickets">
                            <p class="mt-2 text-sm text-muted-foreground">
                                Choose your tickets and we'll hold them while you pay.
                            </p>
                            <Link
                                :href="`/events/${event.id}/book`"
                                class="mt-5 block w-full rounded-lg bg-brand px-4 py-3 text-center font-semibold text-brand-foreground transition hover:bg-brand-hover"
                            >
                                Book tickets
                            </Link>
                        </template>

                        <div
                            v-else
                            class="mt-5 rounded-lg bg-muted px-4 py-3 text-center font-semibold text-muted-foreground"
                        >
                            {{ acceptsBookings ? 'Sold out' : 'Bookings closed' }}
                        </div>
                    </div>
                </aside>

                <div class="space-y-6 lg:col-span-2 lg:col-start-1 lg:row-start-1">
                    <img
                        v-if="event.image_url"
                        v-bind="eventCardImage(event.image_url)"
                        sizes="(min-width: 1024px) 650px, calc(100vw - 32px)"
                        width="1280"
                        height="768"
                        fetchpriority="high"
                        alt=""
                        class="aspect-[5/3] w-full rounded-xl object-cover"
                    />

                    <section :class="cardClass" aria-labelledby="details">
                        <h2 id="details" class="text-xl font-bold text-foreground">Event details</h2>
                        <dl class="mt-5 space-y-4 text-muted-foreground">
                            <div class="relative pl-8">
                                <dt>
                                    <CalendarDays class="absolute top-0.5 left-0 size-5" aria-hidden="true" />
                                    <span class="sr-only">Date</span>
                                </dt>
                                <dd class="text-foreground">{{ formatFullDay(event.starts_at) }}</dd>
                            </div>
                            <div class="relative pl-8">
                                <dt>
                                    <Clock class="absolute top-0.5 left-0 size-5" aria-hidden="true" />
                                    <span class="sr-only">Time</span>
                                </dt>
                                <dd class="text-foreground">{{ formatTime(event.starts_at) }} – {{ formatTime(event.ends_at) }}</dd>
                            </div>
                            <div v-if="event.venue || event.location" class="relative pl-8">
                                <dt>
                                    <MapPin class="absolute top-0.5 left-0 size-5" aria-hidden="true" />
                                    <span class="sr-only">Venue</span>
                                </dt>
                                <dd class="text-foreground">{{ event.venue }}</dd>
                                <dd v-if="event.location" class="text-sm">{{ event.location }}</dd>
                            </div>
                        </dl>
                        <template v-if="event.description">
                            <h3 class="mt-6 font-semibold text-foreground">About this event</h3>
                            <p class="mt-1 whitespace-pre-line text-muted-foreground">{{ event.description }}</p>
                        </template>
                        <template v-if="event.venue_details">
                            <h3 class="mt-6 font-semibold text-foreground">Getting there</h3>
                            <p class="mt-1 whitespace-pre-line text-muted-foreground">{{ event.venue_details }}</p>
                        </template>
                    </section>

                    <section :class="cardClass" aria-labelledby="tickets">
                        <div class="flex items-center justify-between">
                            <h2 id="tickets" class="text-xl font-bold text-foreground">Tickets</h2>
                            <span class="text-sm text-muted-foreground">{{ availableTickets }} remaining</span>
                        </div>

                        <ul v-if="event.ticket_types.length" class="mt-5 space-y-3">
                            <li
                                v-for="ticket in event.ticket_types"
                                :key="ticket.id"
                                class="flex items-center justify-between gap-4 rounded-lg border border-line p-4"
                            >
                                <div>
                                    <h3 class="font-semibold text-foreground">{{ ticket.name }}</h3>
                                    <p class="mt-1 font-medium text-brand-strong">{{ formatPrice(ticket.price) }}</p>
                                </div>
                                <span v-if="ticket.available_quantity > 0" class="text-sm text-muted-foreground">
                                    {{ ticket.available_quantity }} available
                                </span>
                                <span v-else class="rounded-full bg-muted px-3 py-1 text-xs font-medium text-muted-foreground">Sold out</span>
                            </li>
                        </ul>
                        <p v-else class="py-8 text-center text-muted-foreground">No tickets are available for this event.</p>
                    </section>

                    <EventGallery v-if="event.gallery_urls.length" :title="event.title" :images="event.gallery_urls" />

                    <section :class="cardClass" aria-labelledby="organizer">
                        <h2 id="organizer" class="text-xl font-bold text-foreground">Organizer</h2>
                        <p class="mt-3 font-semibold text-foreground">{{ event.organizer.name }}</p>
                        <p v-if="event.organizer.bio" class="mt-1 line-clamp-3 text-muted-foreground">{{ event.organizer.bio }}</p>
                        <Link :href="event.organizer.url" class="mt-3 inline-block font-semibold text-brand-strong hover:underline">
                            More from {{ event.organizer.name }}
                        </Link>
                    </section>
                </div>
            </div>
        </main>
    </div>
</template>

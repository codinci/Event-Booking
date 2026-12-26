<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { formatMinute } from '@/lib/dates';
import { eventCardImage } from '@/lib/eventImage';
import { formatPrice } from '@/lib/money';
import type { EventCardData } from '@/types/events';

const props = withDefaults(
    defineProps<{
        event: EventCardData;
        /** Visible without scrolling, so its image shouldn't wait. */
        eager?: boolean;
        priority?: boolean;
        heading?: 'h2' | 'h3';
    }>(),
    { eager: false, priority: false, heading: 'h2' },
);

const hasTickets = computed(() => props.event.ticket_types.some((ticket) => ticket.available_quantity > 0));
const lowestPrice = computed(() => {
    const prices = props.event.ticket_types.map((ticket) => Number(ticket.price));

    return prices.length ? Math.min(...prices) : null;
});
</script>

<template>
    <article class="relative flex flex-col overflow-hidden rounded-xl border border-line bg-card shadow-sm transition focus-within:border-brand hover:border-brand">
        <!-- Loading hints come before the source so that they apply when the
             browser picks a file. -->
        <img
            v-if="event.image_url"
            :loading="eager ? 'eager' : 'lazy'"
            :fetchpriority="priority ? 'high' : 'auto'"
            decoding="async"
            width="640"
            height="384"
            v-bind="eventCardImage(event.image_url)"
            alt=""
            class="h-48 w-full object-cover"
        />
        <div v-else class="flex h-48 w-full items-center justify-center bg-brand/10 text-sm text-brand-strong" aria-hidden="true">Gather</div>

        <div class="flex flex-1 flex-col p-5">
            <p v-if="event.category" class="text-xs font-semibold tracking-wide text-brand-strong uppercase">{{ event.category }}</p>
            <component :is="heading" class="mt-1 text-lg font-bold text-foreground">
                <!-- Stretched over the card, so there is one link to tab to. -->
                <Link :href="`/events/${event.id}`" class="after:absolute after:inset-0">{{ event.title }}</Link>
            </component>
            <p class="mt-2 text-sm text-muted-foreground">{{ formatMinute(event.starts_at) }}</p>
            <p v-if="event.venue || event.location" class="text-sm text-muted-foreground">
                {{ [event.venue, event.location].filter(Boolean).join(' · ') }}
            </p>
            <p v-if="event.description" class="mt-3 line-clamp-2 text-sm text-muted-foreground">{{ event.description }}</p>

            <div class="mt-auto flex items-center justify-between gap-4 pt-5">
                <p class="text-sm text-muted-foreground">
                    <template v-if="lowestPrice !== null">
                        <span v-if="lowestPrice > 0">From </span>
                        <span class="font-semibold text-foreground">{{ formatPrice(lowestPrice) }}</span>
                    </template>
                    <template v-else>No tickets</template>
                </p>
                <span v-if="!hasTickets" class="rounded-full bg-muted px-3 py-1 text-xs font-medium text-muted-foreground">Sold out</span>
                <span v-else class="text-sm font-semibold text-brand-strong" aria-hidden="true">View event →</span>
            </div>
        </div>
    </article>
</template>

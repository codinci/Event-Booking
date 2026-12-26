<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { formatDay } from '@/lib/dates';
import { checkIn } from '@/routes/organizer/events';

defineProps<{
    events: { id: number; title: string; starts_at: string; issued: number; checked_in: number }[];
}>();

const percent = (event: { issued: number; checked_in: number }) => Math.round((event.checked_in / event.issued) * 100);
</script>

<template>
    <figure class="rounded-xl border border-line bg-card p-5 shadow-sm">
        <figcaption>
            <h3 class="font-semibold text-foreground">Attendance</h3>
            <p class="mt-0.5 text-sm text-muted-foreground">Tickets checked in out of tickets sold, per event</p>
        </figcaption>
        <p v-if="!events.length" class="py-10 text-center text-sm text-muted-foreground">No tickets sold yet.</p>
        <ul v-else class="mt-4 space-y-4">
            <li v-for="event in events" :key="event.id">
                <div class="flex items-baseline justify-between gap-3 text-sm">
                    <Link :href="checkIn(event.id).url" class="min-w-0 truncate font-medium text-foreground hover:underline">{{ event.title }}</Link>
                    <span class="shrink-0 text-foreground tabular-nums">{{ percent(event) }}%</span>
                </div>
                <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-brand/20" aria-hidden="true">
                    <div class="h-full rounded-full bg-brand" :style="{ width: `${percent(event)}%` }" />
                </div>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ event.checked_in }} of {{ event.issued }} checked in · {{ formatDay(event.starts_at) }}
                </p>
            </li>
        </ul>
    </figure>
</template>

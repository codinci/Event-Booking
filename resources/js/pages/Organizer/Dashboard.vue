<script setup lang="ts">
import { Deferred, Head, Link } from '@inertiajs/vue3';
import AttendanceList from '@/components/AttendanceList.vue';
import BarChart from '@/components/BarChart.vue';
import ChartSkeleton from '@/components/ChartSkeleton.vue';
import { create as createEvent, index as eventsIndex } from '@/routes/organizer/events';
import { index as wallet } from '@/routes/organizer/wallet';

defineProps<{
    upcomingEvents: Array<{
        id: number;
        title: string;
        starts_at: string;
        paid_bookings_count: number;
        ticket_types: Array<{
            name: string;
            sold: number;
            available: number;
        }>;
    }>;
    totalRevenue: number;
    availableBalance: number;
    pendingRefunds: number;
    charts?: {
        earnings: { label: string; value: number }[];
        attendance: { id: number; title: string; starts_at: string; issued: number; checked_in: number }[];
    };
    recentBookings: Array<{
        id: number;
        reference: string;
        user_name: string;
        event_title: string;
        status: string;
        created_at: string;
    }>;
}>();
</script>

<template>
    <Head title="Dashboard" />
    <main class="mx-auto w-full max-w-5xl space-y-8 px-4 py-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold text-foreground">Organizer dashboard</h1>
            <div class="flex items-center gap-3">
                <Link :href="eventsIndex().url" class="rounded-lg border border-line bg-card px-4 py-2 text-sm font-semibold text-foreground transition hover:bg-hover">
                    My events
                </Link>
                <Link :href="createEvent().url" class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-brand-foreground shadow-sm transition hover:bg-brand-hover">
                    Create event
                </Link>
            </div>
        </header>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-line bg-card p-5 shadow-sm">
                <p class="text-sm text-muted-foreground">Your earnings</p>
                <p class="mt-1 text-2xl font-bold text-brand-strong">KES {{ totalRevenue.toLocaleString('en-US', { minimumFractionDigits: 2 }) }}</p>
                <p class="mt-1 text-xs text-muted-foreground">80% of sales, without refunds</p>
            </div>
            <div class="rounded-xl border border-line bg-card p-5 shadow-sm">
                <p class="text-sm text-muted-foreground">Available to withdraw</p>
                <p class="mt-1 text-2xl font-bold text-foreground">KES {{ availableBalance.toLocaleString('en-US', { minimumFractionDigits: 2 }) }}</p>
                <Link :href="wallet().url" class="mt-1 inline-block text-xs font-semibold text-brand-strong hover:underline">Open wallet</Link>
            </div>
            <div class="rounded-xl border border-line bg-card p-5 shadow-sm">
                <p class="text-sm text-muted-foreground">Pending refunds</p>
                <p class="mt-1 text-2xl font-bold text-foreground">{{ pendingRefunds }}</p>
            </div>
        </div>

        <Deferred data="charts">
            <template #fallback>
                <div class="grid gap-4 lg:grid-cols-2"><ChartSkeleton /><ChartSkeleton /></div>
            </template>
            <div v-if="charts" class="grid items-start gap-4 lg:grid-cols-2">
                <BarChart title="Your earnings" description="Your share of ticket sales per week, last 12 weeks" period="Week starting" :points="charts.earnings" />
                <AttendanceList :events="charts.attendance" />
            </div>
        </Deferred>

        <div class="space-y-3">
            <h2 class="text-lg font-semibold text-foreground">Upcoming events</h2>
            <ul v-if="upcomingEvents.length" class="divide-y divide-line overflow-hidden rounded-xl border border-line bg-card shadow-sm">
                <li v-for="event in upcomingEvents" :key="event.id" class="p-4">
                    <div class="mb-2 flex items-center justify-between">
                        <p class="font-semibold text-foreground">{{ event.title }}</p>
                        <p class="text-sm text-muted-foreground">{{ event.paid_bookings_count }} paid bookings</p>
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div v-for="tt in event.ticket_types" :key="tt.name" class="text-muted-foreground">
                            {{ tt.name }}: {{ tt.sold }}/{{ tt.sold + tt.available }} sold
                        </div>
                    </div>
                </li>
            </ul>
            <div v-else class="rounded-xl border border-dashed border-line bg-card p-6 text-center">
                <p class="text-sm text-muted-foreground">No upcoming published events.</p>
                <Link :href="createEvent().url" class="mt-2 inline-block text-sm font-semibold text-brand-strong hover:underline">
                    Create your first event
                </Link>
            </div>
        </div>

        <div class="space-y-3">
            <h2 class="text-lg font-semibold text-foreground">Recent bookings</h2>
            <ul v-if="recentBookings.length" class="divide-y divide-line overflow-hidden rounded-xl border border-line bg-card shadow-sm">
                <li v-for="booking in recentBookings" :key="booking.id" class="p-4">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <p class="font-semibold text-foreground">{{ booking.user_name }}</p>
                            <p class="text-sm text-muted-foreground">{{ booking.event_title }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-mono">{{ booking.reference }}</p>
                            <p class="text-sm capitalize text-muted-foreground">{{ booking.status }}</p>
                        </div>
                    </div>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">No recent bookings.</p>
        </div>
    </main>
</template>

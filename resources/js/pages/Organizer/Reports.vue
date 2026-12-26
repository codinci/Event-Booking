<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageLinks from '@/components/PageLinks.vue';
import ReportToolbar from '@/components/ReportToolbar.vue';
import { formatDay } from '@/lib/dates';
import { formatCents } from '@/lib/money';
import { csv, index, pdf } from '@/routes/organizer/reports';
import type { LedgerTotals, Paginated, ReportDates } from '@/types/reports';

const props = defineProps<{
    filters: ReportDates;
    totals: LedgerTotals;
    events: Paginated<LedgerTotals & { id: number; title: string; ends_at: string }>;
}>();

const cards = computed(() => [
    { label: 'Your earnings', amount: props.totals.organizer, highlight: true },
    { label: 'Paid by customers', amount: props.totals.gross },
    { label: 'Platform fee', amount: props.totals.platform_fee },
    { label: 'Refunded', amount: props.totals.refunded },
]);
</script>

<template>
    <Head title="Reports" />
    <main class="mx-auto w-full max-w-6xl space-y-8 px-4 py-8">
        <header>
            <h1 class="text-2xl font-bold text-foreground">Reports</h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Payments received in the period you choose, with their refund status today.
            </p>
        </header>

        <ReportToolbar :dates="filters" :page="index" :csv="csv" :pdf="pdf" />

        <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div v-for="card in cards" :key="card.label" class="rounded-xl border border-line bg-card p-5 shadow-sm">
                <dt class="text-sm text-muted-foreground">{{ card.label }}</dt>
                <dd class="mt-1 text-xl font-bold" :class="card.highlight ? 'text-brand-strong' : 'text-foreground'">{{ formatCents(card.amount) }}</dd>
            </div>
        </dl>

        <section class="space-y-3" aria-labelledby="by-event">
            <h2 id="by-event" class="text-lg font-semibold text-foreground">Revenue by event</h2>
            <div v-if="events.data.length" tabindex="0" role="region" aria-label="Earnings by event" class="overflow-x-auto rounded-xl border border-line bg-card shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-line text-muted-foreground">
                        <tr>
                            <th class="p-3 font-medium">Event</th>
                            <th class="p-3 text-right font-medium">Payments</th>
                            <th class="p-3 text-right font-medium">Paid by customers</th>
                            <th class="p-3 text-right font-medium">Platform fee</th>
                            <th class="p-3 text-right font-medium">Refunds in progress</th>
                            <th class="p-3 text-right font-medium">Refunded</th>
                            <th class="p-3 text-right font-medium">Held by platform</th>
                            <th class="p-3 text-right font-medium">Your earnings</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="event in events.data" :key="event.id">
                            <td class="p-3">
                                <p class="font-semibold text-foreground">{{ event.title }}</p>
                                <p class="text-muted-foreground">Ends {{ formatDay(event.ends_at) }}</p>
                            </td>
                            <td class="p-3 text-right">{{ event.payments }}</td>
                            <td class="p-3 text-right">{{ formatCents(event.gross) }}</td>
                            <td class="p-3 text-right">{{ formatCents(event.platform_fee) }}</td>
                            <td class="p-3 text-right">{{ formatCents(event.refund_pending) }}</td>
                            <td class="p-3 text-right">{{ formatCents(event.refunded) }}</td>
                            <td class="p-3 text-right">{{ formatCents(event.rounding + event.retained + event.held) }}</td>
                            <td class="p-3 text-right font-semibold">{{ formatCents(event.organizer) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="text-sm text-muted-foreground">No payments in this period.</p>
            <p v-if="events.data.length" class="text-sm text-muted-foreground">
                Held by platform covers declined refunds and the cents left when a refund is rounded down to whole shillings for M-PESA.
            </p>
            <PageLinks label="Event pages" :pages="events" />
        </section>
    </main>
</template>

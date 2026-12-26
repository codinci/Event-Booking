<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageLinks from '@/components/PageLinks.vue';
import ReportToolbar from '@/components/ReportToolbar.vue';
import { formatDay } from '@/lib/dates';
import { formatCents } from '@/lib/money';
import { csv, index, pdf } from '@/routes/admin/commission';
import type { LedgerTotals, Paginated, ReportDates } from '@/types/reports';

const props = defineProps<{
    filters: ReportDates;
    totals: LedgerTotals;
    events: Paginated<LedgerTotals & { id: number; title: string; organizer_id: number; organizer_name: string; ends_at: string }>;
    shortfalls: { organizer_id: number; name: string; amount: number }[];
}>();

const parts = computed(() => [
    { label: 'Platform commission', amount: props.totals.platform_fee, hint: '20% of confirmed sales, kept when a booking is cancelled' },
    { label: 'Organizer earnings', amount: props.totals.organizer, hint: '80% of sales that were not refunded' },
    { label: 'Refunds in progress', amount: props.totals.refund_pending, hint: 'Owed to customers' },
    { label: 'Refunded', amount: props.totals.refunded, hint: 'Paid back to customers' },
    { label: 'Refund rounding', amount: props.totals.rounding, hint: 'Cents M-PESA cannot pay out. Not commission' },
    { label: 'Declined refunds', amount: props.totals.retained, hint: 'Held by the platform. Not commission' },
    { label: 'Other held', amount: props.totals.held, hint: 'Cancelled without a refund on record. Needs checking' },
]);
</script>

<template>
    <Head title="Commission" />
    <main class="mx-auto w-full max-w-6xl space-y-8 px-4 py-8">
        <header>
            <h1 class="text-2xl font-bold text-foreground">Commission</h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Payments received in the period you choose, with their refund status today.
            </p>
        </header>

        <ReportToolbar :dates="filters" :page="index" :csv="csv" :pdf="pdf" />

        <section class="rounded-xl border border-line bg-card p-5 shadow-sm" aria-labelledby="collected">
            <h2 id="collected" class="flex flex-wrap justify-between gap-2 text-lg font-semibold text-foreground">
                <span>Collected from {{ totals.payments }} {{ totals.payments === 1 ? 'payment' : 'payments' }}</span>
                <span>{{ formatCents(totals.gross) }}</span>
            </h2>
            <dl class="mt-3 divide-y divide-line">
                <div v-for="part in parts" :key="part.label" class="flex justify-between gap-4 py-2 text-sm">
                    <dt>
                        <span class="font-medium text-foreground">{{ part.label }}</span>
                        <span class="block text-muted-foreground">{{ part.hint }}</span>
                    </dt>
                    <dd class="font-semibold text-foreground">{{ formatCents(part.amount) }}</dd>
                </div>
            </dl>
        </section>

        <section v-if="shortfalls.length" class="space-y-2 rounded-xl border border-destructive/40 bg-destructive/10 p-5" aria-labelledby="shortfalls">
            <h2 id="shortfalls" class="text-lg font-semibold text-foreground">Organizer shortfalls</h2>
            <p class="text-sm text-foreground">
                These organizers withdrew or requested more than they have now earned, because payments were refunded afterwards. Their next earnings
                cover it first.
            </p>
            <ul class="text-sm">
                <li v-for="shortfall in shortfalls" :key="shortfall.organizer_id" class="flex justify-between gap-4 py-1">
                    <span>{{ shortfall.name }}</span>
                    <span class="font-semibold">{{ formatCents(shortfall.amount) }}</span>
                </li>
            </ul>
        </section>

        <section class="space-y-3" aria-labelledby="by-event">
            <h2 id="by-event" class="text-lg font-semibold text-foreground">By event</h2>
            <div v-if="events.data.length" tabindex="0" role="region" aria-label="Commission by event" class="overflow-x-auto rounded-xl border border-line bg-card shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-line text-muted-foreground">
                        <tr>
                            <th class="p-3 font-medium">Event</th>
                            <th class="p-3 font-medium">Organizer</th>
                            <th class="p-3 text-right font-medium">Collected</th>
                            <th class="p-3 text-right font-medium">Commission</th>
                            <th class="p-3 text-right font-medium">Refunds in progress</th>
                            <th class="p-3 text-right font-medium">Refunded</th>
                            <th class="p-3 text-right font-medium">Held or rounding</th>
                            <th class="p-3 text-right font-medium">Organizer earnings</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="event in events.data" :key="`${event.id}-${event.organizer_id}`">
                            <td class="p-3">
                                <p class="font-semibold text-foreground">{{ event.title }}</p>
                                <p class="text-muted-foreground">Ends {{ formatDay(event.ends_at) }}</p>
                            </td>
                            <td class="p-3">{{ event.organizer_name }}</td>
                            <td class="p-3 text-right">{{ formatCents(event.gross) }}</td>
                            <td class="p-3 text-right font-semibold">{{ formatCents(event.platform_fee) }}</td>
                            <td class="p-3 text-right">{{ formatCents(event.refund_pending) }}</td>
                            <td class="p-3 text-right">{{ formatCents(event.refunded) }}</td>
                            <td class="p-3 text-right">{{ formatCents(event.rounding + event.retained + event.held) }}</td>
                            <td class="p-3 text-right">{{ formatCents(event.organizer) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="text-sm text-muted-foreground">No payments in this period.</p>
            <PageLinks label="Event pages" :pages="events" />
        </section>
    </main>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import CheckoutSteps from '@/components/CheckoutSteps.vue';
import { formatMinute } from '@/lib/dates';
import { formatPrice, formatShillings } from '@/lib/money';
import { store } from '@/routes/bookings';

interface TicketType {
    id: number;
    name: string;
    price: string | number;
    available_quantity: number;
}

interface BookingItem {
    ticket_type_id: number;
    quantity: number;
}

const props = defineProps<{
    event: {
        id: number;
        title: string;
        venue: string | null;
        starts_at: string;
        ends_at: string;
        ticket_types: TicketType[];
    };
    pendingItems: BookingItem[];
}>();

const form = useForm<{ items: BookingItem[] }>({
    items: props.event.ticket_types.map((ticket) => ({
        ticket_type_id: ticket.id,
        quantity: Number(
            props.pendingItems.find(
                (item) => item.ticket_type_id === ticket.id,
            )?.quantity ?? 0,
        ),
    })),
});

const quantityOf = (ticket: TicketType) =>
    form.items.find((item) => item.ticket_type_id === ticket.id)?.quantity ?? 0;

const setQuantity = (ticket: TicketType, quantity: number) => {
    const item = form.items.find((item) => item.ticket_type_id === ticket.id);

    if (item) {
        item.quantity = Math.max(0, Math.min(quantity, ticket.available_quantity));
    }
};

const selected = computed(() =>
    props.event.ticket_types
        .map((ticket) => ({ ticket, quantity: quantityOf(ticket) }))
        .filter((line) => line.quantity > 0),
);
const total = computed(() =>
    selected.value.reduce((sum, { ticket, quantity }) => sum + Number(ticket.price) * quantity, 0),
);

const submit = () =>
    form
        .transform((data) => ({ items: data.items.filter((item) => item.quantity > 0) }))
        .post(store(props.event.id).url, { preserveScroll: true });

const stepClass =
    'flex size-11 items-center justify-center rounded-lg border border-line bg-card text-lg font-semibold text-foreground transition hover:border-brand hover:bg-hover disabled:cursor-not-allowed disabled:opacity-40';
</script>

<template>
    <Head :title="`Book ${event.title}`" />
    <main id="content" class="mx-auto w-full max-w-5xl space-y-6 px-4 py-6">
        <header>
            <Link :href="`/events/${event.id}`" class="text-sm font-semibold text-brand-strong hover:underline">← Back to event</Link>
            <h1 class="mt-2 text-2xl font-bold text-foreground sm:text-3xl">Book {{ event.title }}</h1>
            <p class="mt-1 text-muted-foreground">{{ formatMinute(event.starts_at) }}<template v-if="event.venue"> · {{ event.venue }}</template></p>
        </header>

        <CheckoutSteps :current="1" />

        <form class="grid gap-6 lg:grid-cols-3" @submit.prevent="submit">
            <section class="rounded-xl border border-line bg-card p-5 shadow-sm sm:p-6 lg:col-span-2" aria-labelledby="choose">
                <h2 id="choose" class="text-xl font-bold text-foreground">Choose your tickets</h2>
                <ul class="mt-5 space-y-3">
                    <li
                        v-for="ticket in event.ticket_types"
                        :key="ticket.id"
                        class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 rounded-lg border border-line p-4"
                    >
                        <div>
                            <h3 :id="`ticket-${ticket.id}`" class="font-semibold text-foreground">{{ ticket.name }}</h3>
                            <p class="mt-1 font-medium text-brand-strong">{{ formatPrice(ticket.price) }}</p>
                            <p class="mt-1 text-sm text-muted-foreground">{{ ticket.available_quantity }} available</p>
                        </div>
                        <div v-if="ticket.available_quantity > 0" class="flex items-center gap-2" role="group" :aria-labelledby="`ticket-${ticket.id}`">
                            <button type="button" :class="stepClass" :aria-label="`One fewer ${ticket.name} ticket`" :disabled="quantityOf(ticket) <= 0" @click="setQuantity(ticket, quantityOf(ticket) - 1)">−</button>
                            <output class="w-8 text-center font-semibold text-foreground tabular-nums" aria-live="polite">{{ quantityOf(ticket) }}</output>
                            <button type="button" :class="stepClass" :aria-label="`One more ${ticket.name} ticket`" :disabled="quantityOf(ticket) >= ticket.available_quantity" @click="setQuantity(ticket, quantityOf(ticket) + 1)">+</button>
                        </div>
                        <span v-else class="rounded-full bg-muted px-3 py-1 text-sm text-muted-foreground">Sold out</span>
                    </li>
                </ul>
            </section>

            <aside>
                <div class="sticky top-6 rounded-xl border border-line bg-card p-5 shadow-sm sm:p-6">
                    <h2 class="text-xl font-bold text-foreground">Your order</h2>
                    <dl v-if="selected.length" class="mt-5 space-y-3">
                        <div v-for="{ ticket, quantity } in selected" :key="ticket.id" class="flex justify-between gap-4 text-sm">
                            <dt class="text-muted-foreground">{{ ticket.name }} × {{ quantity }}</dt>
                            <dd class="font-medium text-foreground">{{ formatShillings(Number(ticket.price) * quantity) }}</dd>
                        </div>
                        <div class="flex justify-between border-t border-line pt-4 text-lg font-bold text-foreground">
                            <dt>Total</dt>
                            <dd>{{ formatShillings(total) }}</dd>
                        </div>
                    </dl>
                    <p v-else class="mt-4 text-sm text-muted-foreground">Add at least one ticket to continue.</p>

                    <p v-if="form.errors.items" role="alert" class="mt-4 rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-foreground">
                        {{ form.errors.items }}
                    </p>

                    <button
                        type="submit"
                        class="mt-6 w-full rounded-lg bg-brand px-4 py-3 font-semibold text-brand-foreground transition hover:bg-brand-hover disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="!selected.length || form.processing"
                    >
                        {{ form.processing ? 'Reserving your tickets…' : 'Confirm booking' }}
                    </button>
                    <p class="mt-3 text-xs text-muted-foreground">Your tickets are held for a few minutes while you pay.</p>
                </div>
            </aside>
        </form>
    </main>
</template>

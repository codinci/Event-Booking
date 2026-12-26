<script setup lang="ts">
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { CircleCheck, CircleX, Clock, Download } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watchEffect } from 'vue';
import CheckoutSteps from '@/components/CheckoutSteps.vue';
import { formatFullDay, formatTime } from '@/lib/dates';
import { formatShillings as formatPrice } from '@/lib/money';

interface BookingItem {
    id: number;
    quantity: number;
    unit_price: string | number;
    total: string | number;
    ticket_type: {
        id: number;
        name: string;
    };
}

interface BookingEvent {
    id: number;
    title: string;
    venue: string | null;
    starts_at: string;
    ends_at: string;
}

interface Booking {
    id: number;
    reference: string;
    status: string;
    payment_hold_expires_at: string | null;
    total_amount: string | number;
    created_at: string;
    event: BookingEvent;
    items: BookingItem[];
}

const props = defineProps<{
    booking: Booking;
    paymentGateways: Record<string, string>;
    paymentUrl: string;
    receiptUrl: string;
    tickets: {
        list: { code: string; type: string; status: 'valid' | 'used' | 'cancelled' }[];
        downloads: string[];
    };
    paymentAttempt: {
        status: string;
        refund_status: string | null;
        next_check_at: string | null;
        receipt_number: string | null;
    } | null;
    refund: {
        status: string;
        reason: 'late_payment' | 'customer_cancelled' | 'event_cancelled';
        amount: number;
        rejection_reason: string | null;
    } | null;
    cancellation: {
        url: string;
        refund_amount: number;
        cutoff_hours: number;
    } | null;
}>();

const page = usePage();
const cancelError = computed(() => (page.props.errors as Record<string, string>).booking ?? null);
const cancelling = ref(false);
const cancelBooking = () => {
    if (!props.cancellation) {
        return;
    }

    if (confirm(`Cancel this booking? You'll be refunded ${formatPrice(props.cancellation.refund_amount)} (the ticket price minus the platform fee) to your M-PESA number once an admin approves it.`)) {
        cancelling.value = true;
        router.post(props.cancellation.url, {}, { preserveScroll: true, onFinish: () => (cancelling.value = false) });
    }
};

const refundMessage = computed(() => {
    const refund = props.refund;

    if (!refund) {
        return null;
    }

    const amount = formatPrice(refund.amount);
    const why = {
        late_payment: 'Your payment arrived after the reservation expired.',
        customer_cancelled: 'You cancelled this booking.',
        event_cancelled: 'The organizer cancelled this event.',
    }[refund.reason];

    switch (refund.status) {
        case 'completed':
            return `${why} ${amount} has been refunded to your M-PESA number.`;
        case 'rejected':
            return `${why} Your refund was declined${refund.rejection_reason ? `: ${refund.rejection_reason}` : '.'}`;
        case 'awaiting_approval':
            return `${why} A refund of ${amount} is waiting for approval.`;
        default:
            return `${why} Your refund of ${amount} is being processed.`;
    }
});

const payment = useForm({ gateway: '', phone: import.meta.env.VITE_DARAJA_TEST_PHONE ?? '' });
const now = ref(Date.now());
let timer: ReturnType<typeof setInterval>;
onMounted(() => {
    timer = setInterval(() => (now.value = Date.now()), 1000);
});
onUnmounted(() => clearInterval(timer));
const secondsUntil = (date: string | null) =>
    date ? Math.max(0, Math.ceil((Date.parse(date) - now.value) / 1000)) : 0;
const holdSeconds = computed(() =>
    secondsUntil(props.booking.payment_hold_expires_at),
);
const waiting = computed(() =>
    ['pending', 'review'].includes(props.paymentAttempt?.status ?? ''),
);
const checkSeconds = computed(() =>
    secondsUntil(props.paymentAttempt?.next_check_at ?? null),
);
const { start, stop } = usePoll(
    10000,
    { only: ['booking', 'paymentAttempt', 'tickets', 'refund', 'cancellation'] },
    { autoStart: false },
);
watchEffect(() => {
    if (waiting.value || (props.booking.payment_hold_expires_at && props.booking.status === 'pending')) {
        start();
    } else {
        stop();
    }
});

const countdown = computed(() => `${Math.floor(holdSeconds.value / 60)}:${String(holdSeconds.value % 60).padStart(2, '0')}`);
const holding = computed(() => props.booking.status === 'pending' && holdSeconds.value > 0);
const canPay = computed(() => holding.value && !waiting.value && Object.keys(props.paymentGateways).length > 0);

// With only one way to pay there is nothing to choose.
const gatewayKeys = Object.keys(props.paymentGateways);
if (gatewayKeys.length === 1) {
    payment.gateway = gatewayKeys[0];
}

const heading = computed(() => {
    if (props.booking.status === 'confirmed') {
        return { title: "You're going!", text: 'Your payment went through and your tickets are ready.', icon: CircleCheck };
    }

    if (props.booking.status === 'cancelled') {
        return { title: 'Booking cancelled', text: 'These tickets can no longer be used.', icon: CircleX };
    }

    if (waiting.value) {
        return { title: 'Checking your payment', text: "This page updates by itself. You don't need to pay again.", icon: Clock };
    }

    return holding.value
        ? { title: 'Your tickets are on hold', text: 'Pay before the time runs out to keep them.', icon: Clock }
        : { title: 'Your hold has expired', text: 'The tickets are going back on sale. You can book again if there are any left.', icon: CircleX };
});

const ticketStatus = { valid: 'Ready to use', used: 'Checked in', cancelled: 'Cancelled' } as const;
const primaryClass =
    'rounded-lg bg-brand px-4 py-3 text-center font-semibold text-brand-foreground transition hover:bg-brand-hover disabled:opacity-50';
</script>

<template>
    <Head :title="`Booking ${booking.reference}`" />
    <main id="content" class="mx-auto w-full max-w-3xl space-y-6 px-4 py-6">
        <CheckoutSteps v-if="booking.status !== 'cancelled' && (holding || waiting || booking.status === 'confirmed')" :current="booking.status === 'confirmed' ? 3 : 2" :done="booking.status === 'confirmed'" />

        <header class="rounded-xl border border-line bg-card p-6 shadow-sm" role="status">
            <div class="flex items-start gap-4">
                <component :is="heading.icon" class="mt-1 size-8 shrink-0 text-brand-strong" aria-hidden="true" />
                <div>
                    <h1 class="text-2xl font-bold text-foreground">{{ heading.title }}</h1>
                    <p class="mt-1 text-muted-foreground">{{ heading.text }}</p>
                    <p class="mt-3 text-sm text-muted-foreground">
                        Booking reference <span class="font-mono font-semibold text-foreground">{{ booking.reference }}</span>
                    </p>
                </div>
            </div>
        </header>

        <p v-if="refundMessage" role="status" class="rounded-xl border border-line bg-surface p-4 text-sm text-foreground">
            {{ refundMessage }}
        </p>

        <section v-if="booking.status === 'pending'" class="space-y-4 rounded-xl border border-line bg-card p-6 shadow-sm" aria-labelledby="payment">
            <div class="flex items-baseline justify-between gap-4">
                <h2 id="payment" class="text-lg font-semibold text-foreground">Payment</h2>
                <!-- Read out once by its label, not every second. -->
                <p v-if="holding" role="timer" class="text-sm text-muted-foreground">
                    Time left <strong class="text-lg text-foreground tabular-nums">{{ countdown }}</strong>
                </p>
            </div>

            <div v-if="waiting" role="status" class="flex items-center gap-3 rounded-lg bg-muted p-4 text-sm text-foreground">
                <span class="size-4 shrink-0 animate-spin rounded-full border-2 border-brand border-t-transparent" aria-hidden="true" />
                <span>
                    {{ paymentAttempt?.status === 'review'
                        ? 'The payment is taking longer than expected. Contact support with your booking reference.'
                        : 'Waiting for the payment provider.' }}
                    <template v-if="checkSeconds"> Next check in {{ checkSeconds }} seconds.</template>
                </span>
            </div>
            <p v-if="paymentAttempt?.status === 'failed' && holding" role="alert" class="rounded-lg border border-destructive/40 bg-destructive/10 p-4 text-sm text-foreground">
                That payment didn't go through and you weren't charged. You can try again while your tickets are on hold.
            </p>

            <form v-if="canPay" class="grid gap-4" @submit.prevent="payment.post(paymentUrl)">
                <label v-if="gatewayKeys.length > 1" class="grid gap-1 text-sm font-medium text-foreground">
                    Payment method
                    <select v-model="payment.gateway" class="rounded-lg border border-line bg-card px-3 py-2.5" required>
                        <option value="" disabled>Select a payment method</option>
                        <option v-for="(label, key) in paymentGateways" :key="key" :value="key">
                            {{ label }}
                        </option>
                    </select>
                </label>
                <label v-if="payment.gateway === 'daraja'" class="grid gap-1 text-sm font-medium text-foreground">
                    Sandbox phone number
                    <input v-model="payment.phone" type="tel" placeholder="+254…" class="rounded-lg border border-line bg-card px-3 py-2.5" required />
                </label>
                <p v-if="payment.errors.gateway || payment.errors.phone" role="alert" class="text-sm text-destructive">
                    {{ payment.errors.gateway || payment.errors.phone }}
                </p>
                <button type="submit" :class="primaryClass" :disabled="payment.processing">
                    {{ payment.processing ? 'Paying…' : `Pay ${formatPrice(booking.total_amount)}` }}
                </button>
                <p class="text-xs text-muted-foreground">Sandbox payment. No real money moves.</p>
            </form>
            <Link v-else-if="!holding && !waiting" :href="`/events/${booking.event.id}`" class="inline-block" :class="primaryClass">Back to the event</Link>
        </section>

        <section v-if="tickets.list.length || booking.status === 'confirmed'" class="rounded-xl border border-line bg-card p-6 shadow-sm" aria-labelledby="your-tickets">
            <h2 id="your-tickets" class="text-lg font-semibold text-foreground">Your tickets</h2>
            <template v-if="tickets.list.length">
                <template v-if="tickets.downloads.length">
                    <p class="mt-1 text-sm text-muted-foreground">
                        Each ticket has its own QR code and lets one person in once. Share each one only with the person using it.
                    </p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <a v-for="(url, index) in tickets.downloads" :key="url" :href="url" class="inline-flex items-center gap-2" :class="primaryClass">
                            <Download class="size-5" aria-hidden="true" />
                            Download tickets<template v-if="tickets.downloads.length > 1"> (file {{ index + 1 }})</template>
                        </a>
                    </div>
                </template>
                <ul class="mt-4 divide-y divide-line rounded-lg border border-line">
                    <li v-for="ticket in tickets.list" :key="ticket.code" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                        <span class="text-foreground">{{ ticket.type }} · <span class="font-mono">{{ ticket.code }}</span></span>
                        <span class="text-muted-foreground" :data-ticket-status="ticket.status">{{ ticketStatus[ticket.status] }}</span>
                    </li>
                </ul>
            </template>
            <p v-else class="mt-1 text-sm text-muted-foreground">
                {{ paymentAttempt ? 'Your tickets are being prepared. Refresh this page in a few minutes.' : 'This booking has no payment on record, so it has no tickets.' }}
            </p>
            <a v-if="paymentAttempt?.receipt_number" :href="receiptUrl" class="mt-4 inline-block font-semibold text-brand-strong hover:underline">
                View sandbox receipt
            </a>
        </section>

        <section class="rounded-xl border border-line bg-card p-6 shadow-sm" aria-labelledby="order">
            <h2 id="order" class="text-xl font-bold text-foreground">{{ booking.event.title }}</h2>
            <p class="mt-2 text-sm text-muted-foreground">
                {{ formatFullDay(booking.event.starts_at) }}, {{ formatTime(booking.event.starts_at) }}
                <template v-if="booking.event.venue"><br />{{ booking.event.venue }}</template>
            </p>
            <dl class="mt-5 space-y-2">
                <div v-for="item in booking.items" :key="item.id" class="flex justify-between gap-4 text-sm">
                    <dt class="text-muted-foreground">{{ item.quantity }} × {{ item.ticket_type.name }}</dt>
                    <dd class="font-medium text-foreground">{{ formatPrice(item.total) }}</dd>
                </div>
                <div class="flex justify-between border-t border-line pt-3 text-lg font-bold text-foreground">
                    <dt>Total</dt>
                    <dd>{{ formatPrice(booking.total_amount) }}</dd>
                </div>
            </dl>
            <Link :href="`/events/${booking.event.id}`" class="mt-5 inline-block font-semibold text-brand-strong hover:underline">View event</Link>
        </section>

        <section v-if="cancellation" class="rounded-xl border border-line bg-card p-6 shadow-sm" aria-labelledby="cancel">
            <h2 id="cancel" class="font-semibold text-foreground">Can't make it?</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                You can cancel up to {{ cancellation.cutoff_hours }} hours before the event starts and get
                {{ formatPrice(cancellation.refund_amount) }} back (the ticket price minus the platform fee). Your tickets stop working straight away.
            </p>
            <p v-if="cancelError" role="alert" class="mt-2 text-sm text-destructive">{{ cancelError }}</p>
            <button
                type="button"
                class="mt-4 rounded-lg border border-destructive/40 px-4 py-2 font-semibold text-destructive transition hover:bg-destructive/10 disabled:opacity-50"
                :disabled="cancelling"
                @click="cancelBooking"
            >
                {{ cancelling ? 'Cancelling…' : 'Cancel booking' }}
            </button>
        </section>
    </main>
</template>

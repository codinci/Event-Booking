<script setup lang="ts">
import { Deferred, Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import BarChart from '@/components/BarChart.vue';
import ChartSkeleton from '@/components/ChartSkeleton.vue';
import InputError from '@/components/InputError.vue';
import PageLinks from '@/components/PageLinks.vue';
import { formatDay, formatMinute } from '@/lib/dates';
import { formatCents, largestWithdrawal, withdrawalProblem } from '@/lib/money';
import { index as walletIndex } from '@/routes/organizer/wallet';
import { index as reports } from '@/routes/organizer/reports';
import { store as sendCode, verify as verifyCode } from '@/routes/organizer/wallet/phone';
import { cancel as cancelWithdrawal, store as storeWithdrawal } from '@/routes/organizer/wallet/withdrawals';
import type { Paginated, ReportDates } from '@/types/reports';

type Withdrawal = {
    id: number;
    number: string;
    amount: number;
    phone: string;
    status: 'requested' | 'sending' | 'sent' | 'review' | 'completed' | 'failed' | 'cancelled';
    reason: string | null;
    transaction_id: string | null;
    simulated: boolean;
    created_at: string;
    completed_at: string | null;
};

type Transaction = {
    id: number;
    paid_at: string;
    available_at: string;
    event_title: string;
    booking_reference: string;
    status: 'pending' | 'available' | 'held' | 'refund_pending' | 'refunded' | 'refund_rejected';
    gross: number;
    share: number;
};

const props = defineProps<{
    balance: {
        pending: number;
        settled: number;
        refund_pending: number;
        reserved: number;
        withdrawn: number;
        available: number;
        shortfall: number;
    };
    destination: { phone: string; verified_at: string } | null;
    verification: { phone: string; expires_at: string } | null;
    payouts: {
        enabled: boolean;
        mode: 'fake' | 'daraja';
        minimum: number;
        maximum: number;
        idempotency_key: string;
    };
    withdrawals: Paginated<Withdrawal>;
    transactions: Paginated<Transaction>;
    filters: ReportDates & { status: string | null };
    statuses: Record<string, string>;
    trends?: { earnings: Point[]; withdrawals: Point[] };
}>();

type Point = { label: string; value: number };

const filters = reactive({ status: props.filters.status ?? '', from: props.filters.from ?? '', to: props.filters.to ?? '' });
const filtering = ref(false);
const filtered = computed(() => Boolean(props.filters.status || props.filters.from || props.filters.to));
const applyFilters = () =>
    router.get(walletIndex.url({ query: Object.fromEntries(Object.entries(filters).filter(([, value]) => value)) }), {}, {
        only: ['transactions', 'filters'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => (filtering.value = true),
        onFinish: () => (filtering.value = false),
    });
const clearFilters = () => {
    Object.assign(filters, { status: '', from: '', to: '' });
    applyFilters();
};

const page = usePage();
const withdrawalError = computed(() => (page.props.errors as Record<string, string>).withdrawal);

const cards = computed(() => [
    { label: 'Available', amount: props.balance.available, hint: 'From events that have ended', highlight: true },
    { label: 'Pending', amount: props.balance.pending, hint: 'Available once each event ends' },
    { label: 'Being paid out', amount: props.balance.reserved, hint: 'Set aside for open withdrawals' },
    { label: 'Withdrawn', amount: props.balance.withdrawn, hint: 'Already paid to you' },
]);

const changingPhone = ref(false);
const phoneForm = useForm({ phone: '' });
const codeForm = useForm({ code: '' });

const requestCode = () =>
    phoneForm.post(sendCode().url, {
        preserveScroll: true,
        onSuccess: () => {
            changingPhone.value = false;
            phoneForm.reset();
            codeForm.reset();
        },
    });
const submitCode = () =>
    codeForm.post(verifyCode().url, { preserveScroll: true, onSuccess: () => codeForm.reset() });

const limits = computed(() => ({
    available: props.balance.available,
    minimum: props.payouts.minimum,
    maximum: props.payouts.maximum,
}));
const withdrawForm = useForm({ amount: '' });
const amountProblem = computed(() =>
    String(withdrawForm.amount) === '' ? undefined : (withdrawalProblem(withdrawForm.amount, limits.value) ?? undefined),
);

const withdraw = () => {
    if (withdrawalProblem(withdrawForm.amount, limits.value) !== null) {
        return;
    }

    withdrawForm
        .transform((data) => ({ ...data, idempotency_key: props.payouts.idempotency_key }))
        .post(storeWithdrawal().url, { preserveScroll: true, onSuccess: () => withdrawForm.reset() });
};

const cancelling = ref<number | null>(null);
const cancel = (withdrawal: Withdrawal) => {
    cancelling.value = withdrawal.id;
    router.post(cancelWithdrawal(withdrawal.id).url, {}, {
        preserveScroll: true,
        onFinish: () => (cancelling.value = null),
    });
};

const withdrawalStatuses: Record<Withdrawal['status'], { label: string; hint?: string }> = {
    requested: { label: 'Requested', hint: 'Will be paid automatically, usually within a minute.' },
    sending: { label: 'Sending' },
    sent: { label: 'Sent', hint: 'Waiting for M-PESA to confirm.' },
    review: { label: 'Being checked', hint: 'M-PESA did not confirm this payout. An admin is checking it, and the money stays set aside until then.' },
    completed: { label: 'Paid' },
    failed: { label: 'Failed', hint: 'The money is back in your balance. You can request it again.' },
    cancelled: { label: 'Cancelled', hint: 'The money is no longer set aside.' },
};

const transactionStatus = (transaction: Transaction) =>
    ({
        pending: `Pending until ${formatDay(transaction.available_at)}`,
        available: 'Earned',
        held: 'Held: the booking or event is cancelled',
        refund_pending: 'Refund in progress',
        refunded: 'Refunded to the customer',
        refund_rejected: 'Refund declined: held by the platform',
    })[transaction.status];

const counts = (transaction: Transaction) => ['pending', 'available'].includes(transaction.status);

const inputClass = 'w-full rounded-lg border border-line bg-card px-3 py-2 text-sm';
const primaryClass =
    'rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-brand-foreground shadow-sm transition hover:bg-brand-hover disabled:opacity-50';
const secondaryClass =
    'rounded-lg border border-line px-4 py-2 text-sm font-semibold text-foreground transition hover:bg-hover disabled:opacity-50';
</script>

<template>
    <Head title="Wallet" />
    <main class="mx-auto w-full max-w-4xl space-y-8 px-4 py-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-foreground">Wallet</h1>
                <p class="mt-1 text-sm text-muted-foreground">You keep 80% of each ticket sale. The platform keeps 20%.</p>
            </div>
            <Link :href="reports().url" :class="secondaryClass">Reports and statements</Link>
        </header>

        <p v-if="payouts.enabled" class="rounded-xl border border-line bg-surface p-4 text-sm text-foreground">
            <strong>Sandbox.</strong>
            {{ payouts.mode === 'fake' ? 'Withdrawals are simulated and no money moves.' : 'Withdrawals go to the M-PESA sandbox, which moves no real money.' }}
        </p>
        <p v-else class="rounded-xl border border-line bg-surface p-4 text-sm text-foreground">
            Withdrawals are not switched on here. Your balance and history are up to date.
        </p>

        <p v-if="balance.shortfall" role="alert" class="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm text-foreground">
            You have withdrawn or requested {{ formatCents(balance.shortfall) }} more than you have now earned, because payments were refunded
            afterwards. Your next earnings cover this first. Withdrawals that haven't been sent will be cancelled.
        </p>

        <dl class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            <div v-for="card in cards" :key="card.label" class="rounded-xl border border-line bg-card p-3 shadow-sm sm:p-5">
                <dt class="text-sm text-muted-foreground">{{ card.label }}</dt>
                <dd class="mt-1 text-lg font-bold sm:text-xl" :class="card.highlight ? 'text-brand-strong' : 'text-foreground'">{{ formatCents(card.amount) }}</dd>
                <dd class="mt-1 text-xs text-muted-foreground">{{ card.hint }}</dd>
            </div>
        </dl>
        <p v-if="balance.refund_pending" class="text-sm text-muted-foreground">
            {{ formatCents(balance.refund_pending) }} is being refunded to customers and is not part of your balance.
        </p>

        <div v-if="payouts.enabled" class="grid gap-4 md:grid-cols-2">
            <section class="space-y-4 rounded-xl border border-line bg-card p-5 shadow-sm" aria-labelledby="payout-number">
                <h2 id="payout-number" class="text-lg font-semibold text-foreground">Payout number</h2>
                <p v-if="destination" class="text-sm text-foreground">
                    M-PESA number ending {{ destination.phone.slice(-3) }}
                    <span class="block text-muted-foreground">Verified {{ formatDay(destination.verified_at) }}</span>
                </p>

                <form v-if="verification && !changingPhone" class="space-y-3" @submit.prevent="submitCode">
                    <p class="text-sm text-muted-foreground">
                        Enter the 6-digit code for the number ending {{ verification.phone.slice(-3) }}. It expires at
                        {{ formatMinute(verification.expires_at) }}. No SMS is sent in the sandbox: the code is in a file on the server, under
                        <code class="break-all">storage/app/private/payout-codes</code>.
                    </p>
                    <label class="grid gap-1 text-sm font-medium">
                        Code
                        <input
                            v-model="codeForm.code"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="6"
                            required
                            :class="inputClass"
                            :aria-invalid="Boolean(codeForm.errors.code)"
                        />
                    </label>
                    <InputError :message="codeForm.errors.code" />
                    <div class="flex flex-wrap gap-3">
                        <button type="submit" :class="primaryClass" :disabled="codeForm.processing">Verify number</button>
                        <button type="button" :class="secondaryClass" @click="changingPhone = true">New code</button>
                    </div>
                </form>

                <form v-else-if="!destination || changingPhone" class="space-y-3" @submit.prevent="requestCode">
                    <label class="grid gap-1 text-sm font-medium">
                        M-PESA number
                        <input
                            v-model="phoneForm.phone"
                            type="tel"
                            autocomplete="tel"
                            placeholder="0712 345 678"
                            required
                            :class="inputClass"
                            :aria-invalid="Boolean(phoneForm.errors.phone)"
                        />
                    </label>
                    <InputError :message="phoneForm.errors.phone ?? codeForm.errors.code" />
                    <div class="flex flex-wrap gap-3">
                        <button type="submit" :class="primaryClass" :disabled="phoneForm.processing">Get code</button>
                        <button v-if="destination || verification" type="button" :class="secondaryClass" @click="changingPhone = false">Back</button>
                    </div>
                </form>

                <template v-else>
                    <InputError :message="codeForm.errors.code" />
                    <button type="button" :class="secondaryClass" @click="changingPhone = true">Change number</button>
                </template>
            </section>

            <section class="space-y-4 rounded-xl border border-line bg-card p-5 shadow-sm" aria-labelledby="withdraw">
                <h2 id="withdraw" class="text-lg font-semibold text-foreground">Withdraw</h2>
                <p v-if="!destination" class="text-sm text-muted-foreground">Verify a payout number first.</p>
                <p v-else-if="balance.available < payouts.minimum" class="text-sm text-muted-foreground">
                    You need at least {{ formatCents(payouts.minimum) }} available to withdraw. Earnings become available when their event ends.
                </p>
                <form v-else class="space-y-3" @submit.prevent="withdraw">
                    <label class="grid gap-1 text-sm font-medium">
                        Amount (KES)
                        <input
                            v-model="withdrawForm.amount"
                            inputmode="numeric"
                            required
                            aria-describedby="withdraw-hint"
                            :class="inputClass"
                            :aria-invalid="Boolean(amountProblem || withdrawForm.errors.amount)"
                        />
                    </label>
                    <p id="withdraw-hint" class="text-xs text-muted-foreground">M-PESA pays whole shillings. Any cents stay in your balance.</p>
                    <InputError :message="amountProblem ?? withdrawForm.errors.amount" />
                    <div class="flex flex-wrap gap-3">
                        <button type="submit" :class="primaryClass" :disabled="withdrawForm.processing || Boolean(amountProblem)">
                            Withdraw to number ending {{ destination.phone.slice(-3) }}
                        </button>
                        <button type="button" :class="secondaryClass" @click="withdrawForm.amount = String(largestWithdrawal(limits))">
                            Use maximum
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <Deferred data="trends">
            <template #fallback>
                <div class="grid gap-4 md:grid-cols-2"><ChartSkeleton /><ChartSkeleton /></div>
            </template>
            <div v-if="trends" class="grid items-start gap-4 md:grid-cols-2">
                <BarChart title="Earned" description="Your share of ticket sales per month" period="Month" :points="trends.earnings" />
                <BarChart title="Paid out" description="Completed withdrawals per month" period="Month" :points="trends.withdrawals" />
            </div>
        </Deferred>

        <section class="space-y-3" aria-labelledby="withdrawals">
            <h2 id="withdrawals" class="text-lg font-semibold text-foreground">Withdrawals</h2>
            <InputError :message="withdrawalError" />
            <ul v-if="withdrawals.data.length" class="divide-y divide-line overflow-hidden rounded-xl border border-line bg-card shadow-sm">
                <li v-for="withdrawal in withdrawals.data" :key="withdrawal.id" class="flex flex-wrap items-start justify-between gap-4 p-4">
                    <div class="min-w-0 max-w-lg">
                        <p class="font-semibold text-foreground">
                            {{ withdrawalStatuses[withdrawal.status].label }}
                            <span v-if="withdrawal.simulated" class="font-normal text-muted-foreground">(simulated)</span>
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ withdrawal.number }} · {{ formatMinute(withdrawal.created_at) }} · to number ending {{ withdrawal.phone.slice(-3) }}
                        </p>
                        <p v-if="withdrawal.reason" class="text-sm text-foreground">{{ withdrawal.reason }}</p>
                        <p v-if="withdrawalStatuses[withdrawal.status].hint" class="text-sm text-muted-foreground">
                            {{ withdrawalStatuses[withdrawal.status].hint }}
                        </p>
                        <p v-if="withdrawal.transaction_id" class="text-sm text-muted-foreground">Transaction {{ withdrawal.transaction_id }}</p>
                    </div>
                    <div class="space-y-2 sm:text-right">
                        <p class="font-semibold text-foreground">{{ formatCents(withdrawal.amount) }}</p>
                        <button
                            v-if="withdrawal.status === 'requested'"
                            type="button"
                            class="text-sm font-semibold text-brand-strong hover:underline disabled:opacity-50"
                            :disabled="cancelling === withdrawal.id"
                            :aria-label="`Cancel ${withdrawal.number}`"
                            @click="cancel(withdrawal)"
                        >
                            Cancel
                        </button>
                    </div>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">No withdrawals yet.</p>
            <PageLinks label="Withdrawal pages" :pages="withdrawals" />
        </section>

        <section class="space-y-3" aria-labelledby="transactions">
            <h2 id="transactions" class="text-lg font-semibold text-foreground">Ticket payments</h2>
            <form class="flex flex-wrap items-end gap-3" aria-label="Filter ticket payments" @submit.prevent="applyFilters">
                <label class="grid gap-1 text-sm font-medium">
                    Status
                    <select v-model="filters.status" :class="inputClass" @change="applyFilters">
                        <option value="">All</option>
                        <option v-for="(label, key) in statuses" :key="key" :value="key">{{ label }}</option>
                    </select>
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Paid from
                    <input v-model="filters.from" type="date" :max="filters.to || undefined" :class="inputClass" @change="applyFilters" />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Until
                    <input v-model="filters.to" type="date" :min="filters.from || undefined" :class="inputClass" @change="applyFilters" />
                </label>
                <button v-if="filtered" type="button" :class="secondaryClass" @click="clearFilters">Clear</button>
                <InputError :message="(page.props.errors as Record<string, string>).to ?? (page.props.errors as Record<string, string>).from" />
            </form>
            <ul v-if="transactions.data.length" :aria-busy="filtering" :class="{ 'opacity-50': filtering }" class="divide-y divide-line overflow-hidden rounded-xl border border-line bg-card shadow-sm">
                <li v-for="transaction in transactions.data" :key="transaction.id" class="flex flex-wrap items-start justify-between gap-4 p-4">
                    <div class="min-w-0">
                        <p class="font-semibold text-foreground">{{ transaction.event_title }}</p>
                        <p class="text-sm text-muted-foreground">{{ transaction.booking_reference }} · {{ formatMinute(transaction.paid_at) }}</p>
                        <p class="text-sm text-muted-foreground">{{ transactionStatus(transaction) }}</p>
                    </div>
                    <div class="sm:text-right">
                        <p class="font-semibold" :class="counts(transaction) ? 'text-foreground' : 'text-muted-foreground line-through'">
                            {{ formatCents(transaction.share) }}
                        </p>
                        <p class="text-sm text-muted-foreground">of {{ formatCents(transaction.gross) }}</p>
                    </div>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">{{ filtered ? 'No payments match these filters.' : 'No ticket payments yet.' }}</p>
            <PageLinks label="Payment pages" :pages="transactions" />
        </section>
    </main>
</template>

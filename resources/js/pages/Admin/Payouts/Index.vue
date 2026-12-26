<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PageLinks from '@/components/PageLinks.vue';
import { formatMinute } from '@/lib/dates';
import { formatCents } from '@/lib/money';
import { index, resolve } from '@/routes/admin/payouts';
import type { Paginated } from '@/types/reports';

type Payout = {
    id: number;
    number: string;
    organizer: string;
    amount: number;
    phone: string;
    gateway: 'fake' | 'daraja' | null;
    status: string;
    result_desc: string | null;
    transaction_id: string | null;
    created_at: string;
    can_resolve: boolean;
    history: { id: number; status: string; note: string | null; actor: string | null; created_at: string }[];
};

const props = defineProps<{
    mode: 'fake' | 'daraja';
    filter: 'review' | 'open' | 'all';
    counts: { review: number; open: number };
    payouts: Paginated<Payout>;
}>();

const page = usePage();
const error = computed(() => (page.props.errors as Record<string, string>).payout);

const tabs = computed(() => [
    { key: 'review', label: `Needs review (${props.counts.review})` },
    { key: 'open', label: `In progress (${props.counts.open})` },
    { key: 'all', label: 'All' },
]);

const statusLabel = (status: string) => ({ review: 'Needs review', completed: 'Paid' })[status] ?? status.charAt(0).toUpperCase() + status.slice(1);

const resolving = ref<number | null>(null);
const form = useForm({ outcome: '' as '' | 'completed' | 'failed', transaction_id: '', note: '' });

const open = (payout: Payout) => {
    form.reset();
    form.clearErrors();
    resolving.value = payout.id;
};

const submit = (payout: Payout) =>
    form
        .transform((data) => ({ ...data, transaction_id: data.outcome === 'completed' ? data.transaction_id : null }))
        .post(resolve(payout.id).url, { preserveScroll: true, onSuccess: () => (resolving.value = null) });

const inputClass = 'w-full rounded-lg border border-line bg-card px-3 py-2 text-sm font-normal';
</script>

<template>
    <Head title="Payouts" />
    <main class="mx-auto w-full max-w-4xl space-y-6 px-4 py-8">
        <header>
            <h1 class="text-2xl font-bold text-foreground">Payouts</h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Organizer withdrawals are sent automatically.
                {{ mode === 'fake' ? 'Payouts are currently simulated.' : 'Payouts currently go to the M-PESA sandbox.' }}
                A payout without a clear answer waits here, so it can never be sent twice.
            </p>
        </header>

        <nav aria-label="Payout filters" class="flex flex-wrap gap-2">
            <Link
                v-for="tab in tabs"
                :key="tab.key"
                :href="index({ query: { status: tab.key } }).url"
                class="rounded-lg border border-line px-3 py-1.5 text-sm font-semibold"
                :class="filter === tab.key ? 'bg-brand text-brand-foreground' : 'hover:bg-hover'"
                :aria-current="filter === tab.key ? 'page' : undefined"
            >
                {{ tab.label }}
            </Link>
        </nav>

        <InputError :message="error" />

        <ul v-if="payouts.data.length" class="space-y-4">
            <li v-for="payout in payouts.data" :key="payout.id" class="space-y-4 rounded-xl border border-line bg-card p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 class="font-semibold text-foreground">{{ payout.organizer }}</h2>
                        <p class="text-sm text-muted-foreground">
                            {{ payout.number }} · {{ formatMinute(payout.created_at) }} · to number ending {{ payout.phone.slice(-3) }}
                            <template v-if="payout.gateway === 'fake'"> · simulated</template>
                        </p>
                        <p v-if="payout.result_desc" class="mt-1 text-sm text-foreground">{{ payout.result_desc }}</p>
                        <p v-if="payout.transaction_id" class="text-sm text-muted-foreground">Transaction {{ payout.transaction_id }}</p>
                    </div>
                    <div class="text-right">
                        <p class="font-semibold text-foreground">{{ formatCents(payout.amount) }}</p>
                        <p class="text-sm text-muted-foreground">{{ statusLabel(payout.status) }}</p>
                    </div>
                </div>

                <details class="text-sm">
                    <summary class="cursor-pointer font-semibold text-foreground">History</summary>
                    <ol class="mt-2 space-y-1 text-muted-foreground">
                        <li v-for="event in payout.history" :key="event.id">
                            {{ formatMinute(event.created_at) }}: {{ statusLabel(event.status)
                            }}<template v-if="event.actor"> by {{ event.actor }}</template
                            ><template v-if="event.note">. {{ event.note }}</template>
                        </li>
                    </ol>
                </details>

                <template v-if="payout.status === 'review'">
                    <p v-if="!payout.can_resolve" class="text-sm text-muted-foreground">
                        This is your own withdrawal, so another admin has to settle it.
                    </p>
                    <button
                        v-else-if="resolving !== payout.id"
                        type="button"
                        class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-brand-foreground transition hover:bg-brand-hover"
                        @click="open(payout)"
                    >
                        Settle payout
                    </button>
                    <form v-else class="space-y-3 border-t border-line pt-4" @submit.prevent="submit(payout)">
                        <fieldset class="space-y-2 text-sm">
                            <legend class="mb-2 font-semibold text-foreground">What does the Daraja portal show for this payout?</legend>
                            <label class="flex gap-2">
                                <input v-model="form.outcome" type="radio" value="completed" required />
                                It was paid
                            </label>
                            <label class="flex gap-2">
                                <input v-model="form.outcome" type="radio" value="failed" required />
                                It was not paid. Return the money to the organizer's balance
                            </label>
                        </fieldset>
                        <InputError :message="form.errors.outcome" />
                        <label v-if="form.outcome === 'completed'" class="grid gap-1 text-sm font-medium">
                            M-PESA transaction ID
                            <input v-model="form.transaction_id" required maxlength="50" :class="inputClass" />
                        </label>
                        <InputError :message="form.errors.transaction_id" />
                        <label class="grid gap-1 text-sm font-medium">
                            How you checked
                            <input v-model="form.note" required maxlength="255" :class="inputClass" />
                        </label>
                        <InputError :message="form.errors.note" />
                        <div class="flex gap-3">
                            <button
                                type="submit"
                                class="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-brand-foreground transition hover:bg-brand-hover disabled:opacity-50"
                                :disabled="form.processing"
                            >
                                Save outcome
                            </button>
                            <button type="button" class="rounded-lg border border-line px-4 py-2 text-sm font-semibold hover:bg-hover" @click="resolving = null">
                                Back
                            </button>
                        </div>
                    </form>
                </template>
            </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">
            {{ filter === 'review' ? 'No payouts need checking.' : 'No payouts here.' }}
        </p>
        <PageLinks label="Payout pages" :pages="payouts" />
    </main>
</template>

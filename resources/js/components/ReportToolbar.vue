<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import InputError from '@/components/InputError.vue';
import type { ReportDates } from '@/types/reports';

type Link = (options: { query: Record<string, string> }) => { url: string };

const props = defineProps<{
    dates: ReportDates;
    /** Wayfinder helpers for the page itself and its two downloads. */
    page: Link;
    csv: Link;
    pdf: Link;
}>();

const form = reactive({ from: props.dates.from ?? '', to: props.dates.to ?? '' });
const problem = computed(() =>
    form.from && form.to && form.to < form.from ? 'The end date is before the start date.' : undefined,
);

const query = (dates: { from: string | null; to: string | null }) => ({
    query: {
        ...(dates.from ? { from: dates.from } : {}),
        ...(dates.to ? { to: dates.to } : {}),
    },
});

const apply = () => {
    if (!problem.value) {
        router.get(props.page(query(form)).url, {}, { preserveScroll: true });
    }
};

const clear = () => {
    form.from = '';
    form.to = '';
    apply();
};

// Downloads match the figures on screen, not dates that haven't been applied.
const csvUrl = computed(() => props.csv(query(props.dates)).url);
const pdfUrl = computed(() => props.pdf(query(props.dates)).url);

const buttonClass = 'rounded-lg border border-line bg-card px-4 py-2 text-sm font-semibold text-foreground transition hover:bg-hover';
</script>

<template>
    <div class="space-y-2">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="apply">
                <label class="grid gap-1 text-sm font-medium">
                    From
                    <input v-model="form.from" type="date" class="rounded-lg border border-line bg-card px-3 py-2 text-sm font-normal" />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    To
                    <input v-model="form.to" type="date" class="rounded-lg border border-line bg-card px-3 py-2 text-sm font-normal" />
                </label>
                <button type="submit" :class="buttonClass">Apply</button>
                <button v-if="dates.from || dates.to" type="button" class="py-2 text-sm font-semibold text-brand-strong hover:underline" @click="clear">
                    Show all time
                </button>
            </form>
            <div class="flex gap-3">
                <a :href="pdfUrl" download :class="buttonClass">Download PDF</a>
                <a :href="csvUrl" download :class="buttonClass">Download CSV</a>
            </div>
        </div>
        <InputError :message="problem" />
    </div>
</template>

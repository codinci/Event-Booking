<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CircleCheck, CircleX } from '@lucide/vue';
import { formatMinute } from '@/lib/dates';
import { resolve } from '@/routes/admin/system/errors';

defineProps<{
    checks: { name: string; ok: boolean; detail: string }[];
    errors: {
        id: number;
        type: string;
        message: string;
        place: string;
        occurrences: number;
        last_request_id: string | null;
        first_seen_at: string;
        last_seen_at: string;
    }[];
}>();
</script>

<template>
    <Head title="System" />

    <main class="mx-auto w-full max-w-5xl space-y-8 px-4 py-8">
        <h1 class="text-2xl font-bold text-foreground">System</h1>

        <section aria-labelledby="checks">
            <h2 id="checks" class="sr-only">Checks</h2>
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="check in checks" :key="check.name" class="flex gap-3 rounded-xl border border-line bg-card p-4 shadow-sm">
                    <CircleCheck v-if="check.ok" class="size-5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                    <CircleX v-else class="size-5 shrink-0 text-destructive" aria-hidden="true" />
                    <div>
                        <p class="font-semibold text-foreground first-letter:uppercase">{{ check.name }}</p>
                        <p class="text-sm" :class="check.ok ? 'text-muted-foreground' : 'text-destructive'">
                            <span class="sr-only">{{ check.ok ? 'Working:' : 'Problem:' }}</span> {{ check.detail }}
                        </p>
                    </div>
                </li>
            </ul>
        </section>

        <section aria-labelledby="errors">
            <h2 id="errors" class="text-lg font-bold text-foreground">Errors</h2>
            <p class="text-sm text-muted-foreground">Repeats are counted together. Names, phone numbers and secrets are removed before anything is saved.</p>

            <p v-if="!errors.length" class="mt-4 rounded-xl border border-line bg-card p-6 text-muted-foreground">No open errors.</p>
            <ul v-else class="mt-4 divide-y divide-line rounded-xl border border-line bg-card shadow-sm">
                <li v-for="error in errors" :key="error.id" class="flex flex-col gap-3 p-4 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 space-y-1">
                        <p class="font-semibold break-words text-foreground">{{ error.message || error.type }}</p>
                        <p class="font-mono text-xs break-all text-muted-foreground">{{ error.type }} · {{ error.place }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ error.occurrences }}× · last {{ formatMinute(error.last_seen_at) }} · first {{ formatMinute(error.first_seen_at) }}
                        </p>
                        <p v-if="error.last_request_id" class="font-mono text-xs break-all text-muted-foreground">Request {{ error.last_request_id }}</p>
                    </div>
                    <button
                        type="button"
                        class="shrink-0 self-start rounded-lg border border-line px-3 py-2 text-sm font-semibold text-foreground transition hover:bg-hover"
                        @click="router.post(resolve(error.id).url, {}, { preserveScroll: true })"
                    >
                        Mark resolved
                    </button>
                </li>
            </ul>
        </section>
    </main>
</template>

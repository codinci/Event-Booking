<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { CalendarHeart, ScanLine, ShieldCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import TopBar from '@/components/TopBar.vue';
import { Toaster } from '@/components/ui/sonner';
import { enter } from '@/routes/demo';
import type { DemoState } from '@/types/demo';

const demo = computed(() => usePage().props.demo as DemoState | null | undefined);
const starting = ref<string | null>(null);

const roles = [
    {
        key: 'attendee',
        icon: CalendarHeart,
        title: 'Attendee',
        steps: ['Find an event and hold two tickets', 'Pay with the simulated payment', 'Download the QR tickets, or cancel for a refund'],
    },
    {
        key: 'organizer',
        icon: ScanLine,
        title: 'Organizer',
        steps: ['See sales, revenue and attendance', 'Check people in to Nairobi Design Week', 'Withdraw earnings from the wallet'],
    },
    {
        key: 'admin',
        icon: ShieldCheck,
        title: 'Admin',
        steps: ['Approve or reject the waiting refund', 'Review a request to become an organizer', 'Compare commission across events'],
    },
] as const;

const start = (role: 'attendee' | 'organizer' | 'admin') =>
    router.post(enter(role).url, {}, { onStart: () => (starting.value = role), onFinish: () => (starting.value = null) });
</script>

<template>
    <Head title="Demo" />

    <div class="min-h-screen bg-surface text-foreground">
        <TopBar />
        <main id="content" class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
            <div class="max-w-2xl">
                <h1 class="text-4xl font-bold tracking-tight sm:text-5xl">Try Gather from every side</h1>
                <p class="mt-4 text-lg text-muted-foreground">
                    Choose who to be. There is no sign-up. You get your own copy of the data, so change anything you like. You can switch roles whenever
                    you want, and see the same booking from the other side.
                </p>
            </div>

            <ul class="mt-10 grid gap-6 md:grid-cols-3">
                <li v-for="role in roles" :key="role.key" class="flex flex-col rounded-3xl border border-line bg-card p-7">
                    <component :is="role.icon" class="size-8 text-brand-strong" aria-hidden="true" />
                    <h2 class="mt-5 text-2xl font-bold">{{ role.title }}</h2>
                    <ol class="mt-4 mb-8 list-decimal space-y-2 pl-5 text-muted-foreground">
                        <li v-for="step in role.steps" :key="step">{{ step }}</li>
                    </ol>
                    <button
                        type="button"
                        :disabled="starting !== null"
                        class="mt-auto rounded-full bg-brand px-6 py-3 font-semibold text-brand-foreground transition hover:bg-brand-hover disabled:opacity-60"
                        @click="start(role.key)"
                    >
                        {{ starting === role.key ? 'Opening…' : `Continue as ${role.key}` }}
                    </button>
                </li>
            </ul>

            <p class="mt-10 max-w-2xl text-sm text-muted-foreground">
                People, events and money here are invented. No payment, refund, withdrawal, email or text message leaves this site. Your copy is deleted
                after about {{ demo?.minutes ?? 60 }} minutes without use, so please don't enter anything personal.
            </p>
        </main>
        <Toaster />
    </div>
</template>

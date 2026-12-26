<script setup lang="ts">
import { Head, Link, useHttp } from '@inertiajs/vue3';
import { Camera, CameraOff, CircleCheck, CircleX, TriangleAlert } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { formatMinute, formatTime } from '@/lib/dates';
import { cameraProblem, createRepeatFilter, startScanner } from '@/lib/qrScanner';
import { index as eventsIndex } from '@/routes/organizer/events';
import { store } from '@/routes/organizer/events/check-in';

type TicketSummary = { code: string; type: string; checked_in_at: string | null };
type Attendance = { issued: number; checked_in: number };
type ScanResponse = {
    result: 'admitted' | 'duplicate' | 'cancelled' | 'unknown' | 'too_early' | 'ended';
    message: string;
    ticket: TicketSummary | null;
    attendance: Attendance;
};

const props = defineProps<{
    event: { id: number; title: string; venue: string | null; starts_at: string; ends_at: string };
    opensAt: string;
    isOpen: boolean;
    attendance: Attendance;
    recent: TicketSummary[];
}>();

const attendance = ref(props.attendance);
const recent = ref(props.recent);
const last = ref<ScanResponse | null>(null);
const problem = ref<string | null>(null);
const http = useHttp<{ ticket: string }, ScanResponse>({ ticket: '' });

const check = async (ticket: string) => {
    if (http.processing || !ticket.trim()) {
        return;
    }

    problem.value = null;
    http.ticket = ticket;

    try {
        const response = await http.post(store(props.event.id).url);
        last.value = response;
        attendance.value = response.attendance;

        if (response.result === 'admitted' && response.ticket) {
            recent.value = [response.ticket, ...recent.value].slice(0, 10);
        }

        navigator.vibrate?.(response.result === 'admitted' ? 80 : [80, 60, 80]);
    } catch {
        last.value = null;
        problem.value = 'That ticket was not checked. Check your connection and scan it again.';
    } finally {
        // Don't keep a ticket's secret around in the page.
        http.ticket = '';
    }
};

const typed = ref('');
const submitTyped = async () => {
    await check(typed.value);

    if (last.value) {
        typed.value = '';
    }
};

const video = ref<HTMLVideoElement>();
const camera = ref<'off' | 'starting' | 'on'>('off');
const cameraError = ref<string | null>(null);
let stop: (() => void) | undefined;
let gone = false;

const startCamera = async () => {
    cameraError.value = null;
    camera.value = 'starting';
    const isNew = createRepeatFilter();

    try {
        stop = await startScanner(video.value!, (code) => {
            // Skipped scans are not remembered, so one read during a request is tried again.
            if (!http.processing && isNew(code)) {
                void check(code);
            }
        });
        camera.value = 'on';

        // The page was left while the browser was asking for permission.
        if (gone) {
            stopCamera();
        }
    } catch (error) {
        camera.value = 'off';
        cameraError.value = cameraProblem(error);
    }
};
const stopCamera = () => {
    stop?.();
    stop = undefined;
    camera.value = 'off';
};
onBeforeUnmount(() => {
    gone = true;
    stopCamera();
});

const percent = computed(() => (attendance.value.issued ? Math.round((attendance.value.checked_in / attendance.value.issued) * 100) : 0));
const look = computed(() => {
    switch (last.value?.result) {
        case 'admitted':
            return { icon: CircleCheck, class: 'border-emerald-700 bg-emerald-50 text-emerald-950 dark:border-emerald-500 dark:bg-emerald-950 dark:text-emerald-50', title: 'Admit' };
        case 'duplicate':
            return { icon: TriangleAlert, class: 'border-amber-700 bg-amber-50 text-amber-950 dark:border-amber-500 dark:bg-amber-950 dark:text-amber-50', title: 'Already used' };
        default:
            return { icon: CircleX, class: 'border-red-700 bg-red-50 text-red-950 dark:border-red-500 dark:bg-red-950 dark:text-red-50', title: 'Do not admit' };
    }
});
</script>

<template>
    <Head :title="`Check-in: ${event.title}`" />
    <main class="mx-auto w-full max-w-4xl space-y-6 px-4 py-6">
        <header>
            <Link :href="eventsIndex().url" class="text-sm font-semibold text-brand-strong hover:underline">← My events</Link>
            <h1 class="mt-2 text-2xl font-bold text-foreground">Check-in</h1>
            <p class="mt-1 text-muted-foreground">{{ event.title }} · {{ formatMinute(event.starts_at) }}</p>
        </header>

        <p v-if="!isOpen" role="status" class="rounded-xl border border-line bg-surface p-4 text-sm text-foreground">
            Check-in is open from {{ formatMinute(opensAt) }} until {{ formatMinute(event.ends_at) }}. Tickets scanned at other times are not admitted.
        </p>

        <section class="rounded-xl border border-line bg-card p-5 shadow-sm" aria-labelledby="attendance">
            <div class="flex items-baseline justify-between gap-3">
                <h2 id="attendance" class="font-semibold text-foreground">Attendance</h2>
                <p class="text-foreground" data-test="attendance">
                    <strong class="text-2xl tabular-nums">{{ attendance.checked_in }}</strong> of {{ attendance.issued }} checked in
                </p>
            </div>
            <div class="mt-3 h-2 overflow-hidden rounded-full bg-brand/20" aria-hidden="true">
                <div class="h-full rounded-full bg-brand transition-[width]" :style="{ width: `${percent}%` }" />
            </div>
        </section>

        <!-- Always present, so screen readers announce each new result. -->
        <div role="status" aria-live="assertive" aria-atomic="true">
            <div v-if="last" class="flex items-start gap-4 rounded-xl border-2 p-5" :class="look.class" :data-result="last.result">
                <component :is="look.icon" class="size-10 shrink-0" aria-hidden="true" />
                <div>
                    <p class="text-2xl font-bold">{{ look.title }}</p>
                    <p>{{ last.message }}</p>
                    <p v-if="last.ticket" class="mt-1 text-sm">
                        {{ last.ticket.type }} · <span class="font-mono">{{ last.ticket.code }}</span>
                        <template v-if="last.result === 'duplicate' && last.ticket.checked_in_at"> · used at {{ formatTime(last.ticket.checked_in_at) }}</template>
                    </p>
                </div>
            </div>
            <p v-if="problem" class="rounded-xl border-2 border-destructive bg-destructive/10 p-5 font-semibold text-foreground">{{ problem }}</p>
        </div>

        <div class="grid gap-6 md:grid-cols-2">
            <section class="space-y-4 rounded-xl border border-line bg-card p-5 shadow-sm" aria-labelledby="scan">
                <h2 id="scan" class="font-semibold text-foreground">Scan a ticket</h2>
                <div class="relative aspect-square overflow-hidden rounded-lg bg-[#2d2926]">
                    <video ref="video" class="size-full object-cover" muted playsinline aria-label="Camera view" />
                    <div v-if="camera === 'on'" class="pointer-events-none absolute inset-[18%] rounded-2xl border-4 border-white/80" aria-hidden="true" />
                    <p v-else class="absolute inset-0 flex items-center justify-center px-6 text-center text-sm text-white">
                        {{ camera === 'starting' ? 'Starting the camera…' : 'The camera is off. Nothing it sees is saved or sent anywhere.' }}
                    </p>
                </div>
                <p v-if="cameraError" role="alert" class="text-sm text-destructive">{{ cameraError }}</p>
                <button
                    type="button"
                    class="flex w-full items-center justify-center gap-2 rounded-lg bg-brand px-4 py-3 font-semibold text-brand-foreground transition hover:bg-brand-hover disabled:opacity-50"
                    :disabled="camera === 'starting'"
                    @click="camera === 'on' ? stopCamera() : startCamera()"
                >
                    <component :is="camera === 'on' ? CameraOff : Camera" class="size-5" aria-hidden="true" />
                    {{ camera === 'on' ? 'Stop camera' : 'Start camera' }}
                </button>
            </section>

            <div class="space-y-6">
                <section class="rounded-xl border border-line bg-card p-5 shadow-sm" aria-labelledby="type">
                    <h2 id="type" class="font-semibold text-foreground">Type a ticket code</h2>
                    <form class="mt-3 grid gap-3" @submit.prevent="submitTyped">
                        <label for="ticket-code" class="text-sm text-muted-foreground">The code printed under the QR code</label>
                        <input
                            id="ticket-code"
                            v-model="typed"
                            type="text"
                            autocomplete="off"
                            autocapitalize="characters"
                            spellcheck="false"
                            maxlength="20"
                            placeholder="ABCDE-23456"
                            required
                            class="w-full rounded-lg border border-line bg-card px-3 py-3 font-mono tracking-wider text-foreground uppercase placeholder:text-muted-foreground"
                        />
                        <button
                            type="submit"
                            class="rounded-lg border border-brand px-4 py-3 font-semibold text-brand-strong transition hover:bg-brand/10 disabled:opacity-50"
                            :disabled="http.processing"
                        >
                            {{ http.processing ? 'Checking…' : 'Check in' }}
                        </button>
                    </form>
                </section>

                <section aria-labelledby="recent">
                    <h2 id="recent" class="font-semibold text-foreground">Latest check-ins</h2>
                    <ul v-if="recent.length" class="mt-3 divide-y divide-line rounded-xl border border-line bg-card shadow-sm">
                        <li v-for="ticket in recent" :key="ticket.code" class="flex justify-between gap-3 px-4 py-2.5 text-sm">
                            <span class="text-foreground"><span class="font-mono">{{ ticket.code }}</span> · {{ ticket.type }}</span>
                            <span v-if="ticket.checked_in_at" class="text-muted-foreground">{{ formatTime(ticket.checked_in_at) }}</span>
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-sm text-muted-foreground">Nobody has been checked in yet.</p>
                </section>
            </div>
        </div>
    </main>
</template>

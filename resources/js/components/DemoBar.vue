<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { enter, reset, show } from '@/routes/demo';
import type { DemoState } from '@/types/demo';

const demo = computed(() => usePage().props.demo as DemoState | null | undefined);
const busy = ref(false);
const roles = [
    { key: 'attendee', label: 'Attendee' },
    { key: 'organizer', label: 'Organizer' },
    { key: 'admin', label: 'Admin' },
] as const;

const post = (url: string) => router.post(url, {}, { onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
</script>

<template>
    <div v-if="demo" class="bg-[#2d2926] px-4 py-2 text-sm text-white" role="region" aria-label="Demo controls">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-4 gap-y-1">
            <p class="mr-auto">
                <strong>Demo.</strong> Invented data, simulated money.
                <a v-if="!demo.active" :href="show().url" class="font-semibold text-[#f2a17e] underline">Try it as an attendee, organizer or admin</a>
            </p>
            <div v-if="demo.active" class="flex flex-wrap items-center gap-1" role="group" aria-label="View as">
                <button
                    v-for="role in roles"
                    :key="role.key"
                    type="button"
                    :disabled="busy"
                    :aria-pressed="demo.role === role.key"
                    class="rounded-full px-3 py-1 font-semibold transition disabled:opacity-60"
                    :class="demo.role === role.key ? 'bg-brand text-brand-foreground' : 'hover:bg-white/15'"
                    @click="post(enter(role.key).url)"
                >
                    {{ role.label }}
                </button>
                <button type="button" :disabled="busy" class="rounded-full px-3 py-1 underline-offset-4 hover:underline disabled:opacity-60" @click="post(reset().url)">
                    Start over
                </button>
            </div>
        </div>
    </div>
</template>

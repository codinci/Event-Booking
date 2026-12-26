<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import { axisTicks, formatCompact } from '@/lib/chart';
import { formatCents } from '@/lib/money';

const props = defineProps<{
    title: string;
    description: string;
    /** Values are cents. */
    points: { label: string; value: number }[];
    /** What one point covers, for the table heading. */
    period: string;
}>();

const WIDTH = 640;
const HEIGHT = 200;
const LEFT = 44;
const BOTTOM = 24;
const TOP = 8;

const titleId = useId();
const active = ref<number | null>(null);
const total = computed(() => props.points.reduce((sum, point) => sum + point.value, 0));
const ticks = computed(() => axisTicks(Math.max(0, ...props.points.map((point) => point.value)) / 100));
const y = (shillings: number) => HEIGHT - BOTTOM - (shillings / ticks.value[ticks.value.length - 1]) * (HEIGHT - BOTTOM - TOP);
const slot = computed(() => (WIDTH - LEFT) / props.points.length);
const barWidth = computed(() => Math.min(24, slot.value - 6));
const center = (index: number) => LEFT + slot.value * (index + 0.5);

/** Rounded at the top, square on the baseline. */
const bar = (index: number, value: number) => {
    const top = y(value / 100);
    const bottom = HEIGHT - BOTTOM;
    const left = center(index) - barWidth.value / 2;
    const right = left + barWidth.value;
    const radius = Math.min(4, bottom - top);

    return `M${left},${bottom}V${top + radius}Q${left},${top} ${left + radius},${top}H${right - radius}Q${right},${top} ${right},${top + radius}V${bottom}Z`;
};

// Every label on a wide chart, every other one when they would run together.
const labelEvery = computed(() => Math.ceil(props.points.length / 6));
const step = (by: number) => {
    active.value = Math.min(props.points.length - 1, Math.max(0, (active.value ?? (by > 0 ? -1 : props.points.length)) + by));
};
</script>

<template>
    <figure class="rounded-xl border border-line bg-card p-5 shadow-sm">
        <figcaption>
            <h3 :id="titleId" class="font-semibold text-foreground">{{ title }}</h3>
            <p class="mt-0.5 text-sm text-muted-foreground">{{ description }}</p>
        </figcaption>

        <p v-if="total === 0" class="py-10 text-center text-sm text-muted-foreground">Nothing in this period yet.</p>
        <template v-else>
            <div class="relative mt-4">
                <svg
                    :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
                    class="w-full rounded"
                    role="img"
                    tabindex="0"
                    :aria-labelledby="titleId"
                    aria-description="Use the left and right arrow keys to read each bar. The same numbers are in the table below."
                    @keydown.right.prevent="step(1)"
                    @keydown.left.prevent="step(-1)"
                    @blur="active = null"
                    @pointerleave="active = null"
                >
                    <g v-for="tick in ticks" :key="tick">
                        <line :x1="LEFT" :x2="WIDTH" :y1="y(tick)" :y2="y(tick)" class="stroke-line" stroke-width="1" />
                        <text :x="LEFT - 8" :y="y(tick) + 4" text-anchor="end" class="fill-muted-foreground text-[11px]">{{ formatCompact(tick) }}</text>
                    </g>
                    <g v-for="(point, index) in points" :key="point.label">
                        <path v-if="point.value > 0" :d="bar(index, point.value)" class="fill-brand transition-opacity" :opacity="active === null || active === index ? 1 : 0.45" />
                        <text v-if="index % labelEvery === 0" :x="center(index)" :y="HEIGHT - 6" text-anchor="middle" class="fill-muted-foreground text-[11px]">
                            {{ point.label }}
                        </text>
                        <!-- The whole column answers, not only the painted bar. -->
                        <rect :x="center(index) - slot / 2" :y="0" :width="slot" :height="HEIGHT" fill="transparent" @pointerenter="active = index" @pointerdown="active = index" />
                    </g>
                </svg>
                <div
                    v-if="active !== null"
                    aria-live="polite"
                    class="pointer-events-none absolute top-0 -translate-x-1/2 rounded-lg border border-line bg-popover px-3 py-1.5 text-center text-sm whitespace-nowrap shadow-md"
                    :style="{ left: `clamp(4.5rem, ${(center(active) / WIDTH) * 100}%, calc(100% - 4.5rem))` }"
                >
                    <strong class="block text-foreground">{{ formatCents(points[active].value) }}</strong>
                    <span class="text-xs text-muted-foreground">{{ points[active].label }}</span>
                </div>
            </div>
            <details class="mt-3 text-sm">
                <summary class="w-fit cursor-pointer font-semibold text-brand-strong">Show as a table</summary>
                <table class="mt-2 w-full">
                    <thead>
                        <tr class="border-b border-line text-left text-muted-foreground">
                            <th scope="col" class="py-1 font-medium">{{ period }}</th>
                            <th scope="col" class="py-1 text-right font-medium">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="point in points" :key="point.label" class="border-b border-line last:border-0">
                            <td class="py-1 text-foreground">{{ point.label }}</td>
                            <td class="py-1 text-right text-foreground tabular-nums">{{ formatCents(point.value) }}</td>
                        </tr>
                    </tbody>
                </table>
            </details>
        </template>
    </figure>
</template>

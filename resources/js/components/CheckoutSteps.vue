<script setup lang="ts">
/** Where the customer is between choosing tickets and having them. */
defineProps<{ current: 1 | 2 | 3; done?: boolean }>();

const steps = ['Choose tickets', 'Pay', 'Get tickets'];
</script>

<template>
    <ol class="grid grid-cols-3 gap-2" aria-label="Booking progress">
        <li v-for="(step, index) in steps" :key="step" :aria-current="index + 1 === current ? 'step' : undefined">
            <span class="block h-1.5 rounded-full" :class="index < current ? 'bg-brand' : 'bg-line'" />
            <span class="mt-1.5 flex items-center gap-1.5 text-sm" :class="index + 1 === current ? 'font-semibold text-foreground' : 'text-muted-foreground'">
                <span aria-hidden="true">{{ index + 1 < current || (done && index + 1 === current) ? '✓' : `${index + 1}.` }}</span>
                {{ step }}
                <span v-if="index + 1 < current || (done && index + 1 === current)" class="sr-only">(done)</span>
            </span>
        </li>
    </ol>
</template>

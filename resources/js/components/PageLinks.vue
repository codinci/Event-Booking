<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    label: string;
    pages: { prev_page_url: string | null; next_page_url: string | null };
}>();
</script>

<template>
    <nav v-if="pages.prev_page_url || pages.next_page_url" :aria-label="label" class="flex gap-3">
        <Link
            v-if="pages.prev_page_url"
            :href="pages.prev_page_url"
            preserve-scroll
            class="rounded-lg border border-line px-4 py-2 text-sm font-semibold hover:bg-hover"
        >
            Previous
        </Link>
        <Link
            v-if="pages.next_page_url"
            :href="pages.next_page_url"
            preserve-scroll
            class="rounded-lg border border-line px-4 py-2 text-sm font-semibold hover:bg-hover"
        >
            Next
        </Link>
    </nav>
</template>

<script setup lang="ts">
import { ref } from 'vue';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { eventCardImage } from '@/lib/eventImage';

const props = defineProps<{ title: string; images: string[] }>();

const open = ref(false);
const current = ref(0);
const move = (by: number) => (current.value = (current.value + by + props.images.length) % props.images.length);
</script>

<template>
    <section class="rounded-xl border border-line bg-card p-6 shadow-sm" aria-labelledby="gallery">
        <h2 id="gallery" class="text-xl font-bold text-foreground">Photos</h2>
        <ul class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
            <li v-for="(image, index) in images" :key="image">
                <button
                    type="button"
                    class="block w-full overflow-hidden rounded-lg"
                    :aria-label="`Open photo ${index + 1} of ${images.length}`"
                    @click="((current = index), (open = true))"
                >
                    <img v-bind="eventCardImage(image)" alt="" loading="lazy" decoding="async" class="aspect-[5/3] w-full object-cover" />
                </button>
            </li>
        </ul>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-3xl" :aria-describedby="undefined" @keydown.left="move(-1)" @keydown.right="move(1)">
                <DialogTitle>{{ title }}: photo {{ current + 1 }} of {{ images.length }}</DialogTitle>
                <img v-bind="eventCardImage(images[current])" sizes="(min-width: 640px) 720px, 90vw" :alt="`${title}, photo ${current + 1}`" class="max-h-[70vh] w-full rounded-lg object-contain" />
                <div v-if="images.length > 1" class="flex justify-between">
                    <button type="button" class="rounded-lg border border-line px-4 py-2 text-sm font-semibold hover:bg-hover" @click="move(-1)">Previous</button>
                    <button type="button" class="rounded-lg border border-line px-4 py-2 text-sm font-semibold hover:bg-hover" @click="move(1)">Next</button>
                </div>
            </DialogContent>
        </Dialog>
    </section>
</template>

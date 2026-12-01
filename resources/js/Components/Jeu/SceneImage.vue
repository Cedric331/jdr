<script setup>
import { ref } from 'vue';

defineProps({
    image: { type: Object, required: true },
});

const agrandie = ref(false);
</script>

<template>
    <figure
        class="overflow-hidden rounded-lg border border-parchemin-200 bg-parchemin-100 dark:border-encre-700 dark:bg-encre-800"
    >
        <img
            :src="image.url"
            :alt="image.prompt ?? 'Illustration de la scène'"
            loading="lazy"
            class="w-full cursor-zoom-in object-cover transition"
            :class="agrandie ? 'max-h-none' : 'max-h-72'"
            @click="agrandie = !agrandie"
        />
        <figcaption
            v-if="image.prompt"
            class="px-3 py-2 text-xs italic text-stone-500 dark:text-stone-400"
        >
            {{ image.prompt }}
        </figcaption>
    </figure>
</template>

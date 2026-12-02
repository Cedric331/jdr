<script setup>
import { ref } from 'vue';

/**
 * Le « précédemment... ».
 *
 * Il était écrit en base, payé à chaque fin de séance, et affiché nulle
 * part. Le voici, en haut du fil, replié d'un clic : une table qui reprend
 * après deux semaines le lit une fois et n'y revient plus.
 */
defineProps({
    recap: { type: Object, required: true },
});

const ouvert = ref(true);
</script>

<template>
    <div
        class="border-b border-amber-200 bg-amber-50/60 px-4 py-2.5 dark:border-amber-900/50 dark:bg-amber-950/25 sm:px-6"
    >
        <button
            type="button"
            class="flex w-full items-center gap-2 text-left"
            :aria-expanded="ouvert"
            @click="ouvert = !ouvert"
        >
            <span
                class="police-panneau text-xs font-semibold uppercase tracking-wide text-amber-900 dark:text-amber-300"
            >
                {{ recap.titre }}
            </span>
            <span class="ml-auto text-xs text-amber-700 dark:text-amber-400">
                {{ ouvert ? 'Replier' : 'Lire' }}
            </span>
        </button>

        <p
            v-if="ouvert"
            class="texte-recit largeur-lecture mt-2 whitespace-pre-wrap text-stone-700 dark:text-stone-300"
        >
            {{ recap.texte }}
        </p>
    </div>
</template>

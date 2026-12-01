<script setup>
import { computed, inject } from 'vue';

const props = defineProps({
    texte: { type: String, required: true },
    cle: { type: [String, Number], required: true },
});

/**
 * La voix est fournie par la salle : un seul moteur de synthèse pour tout
 * le fil, sinon deux messages pourraient parler en même temps.
 */
const voix = inject('voix', null);

const actif = computed(
    () => voix?.cleEnCours.value === props.cle && voix?.enLecture.value,
);

const libelle = computed(() => {
    if (!actif.value) return 'Écouter ce passage';

    return voix.enPause.value ? 'Reprendre la lecture' : 'Arrêter la lecture';
});
</script>

<template>
    <div v-if="voix?.supportee.value" class="mt-2 flex items-center gap-1">
        <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs transition"
            :class="
                actif
                    ? 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200'
                    : 'text-stone-400 hover:bg-parchemin-100 hover:text-stone-700 dark:text-stone-500 dark:hover:bg-encre-700 dark:hover:text-stone-300'
            "
            :aria-label="libelle"
            :title="libelle"
            @click="voix.basculerLecture(texte, cle)"
        >
            <!-- Haut-parleur : muet au repos, avec ses ondes à la lecture. -->
            <svg
                class="h-4 w-4"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.7"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M11 5 6 9H3v6h3l5 4V5z" />
                <template v-if="actif">
                    <path d="M15.5 8.5a5 5 0 0 1 0 7" />
                    <path d="M18.5 5.5a9 9 0 0 1 0 13" />
                </template>
                <template v-else>
                    <path d="M15.5 9.5a4 4 0 0 1 0 5" />
                </template>
            </svg>

            <span :class="actif ? '' : 'sr-only sm:not-sr-only'">
                {{ actif ? 'En lecture' : 'Écouter' }}
            </span>
        </button>

        <!-- Pause : n'apparaît que pendant la lecture de CE message. -->
        <button
            v-if="actif"
            type="button"
            class="rounded-md px-2 py-1 text-xs text-amber-900 transition hover:bg-amber-100 dark:text-amber-200 dark:hover:bg-amber-900/50"
            :aria-label="voix.enPause.value ? 'Reprendre' : 'Mettre en pause'"
            @click="voix.basculerPause()"
        >
            {{ voix.enPause.value ? 'Reprendre' : 'Pause' }}
        </button>
    </div>
</template>

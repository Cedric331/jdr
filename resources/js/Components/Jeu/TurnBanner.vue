<script setup>
import { computed, onUnmounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';

const props = defineProps({
    tour: Object,
    partie: Object,
});

const maintenant = ref(Date.now());
const horloge = setInterval(() => (maintenant.value = Date.now()), 1000);
onUnmounted(() => clearInterval(horloge));

/**
 * Le minuteur part de la PREMIÈRE validation, pas de l'ouverture du tour :
 * tant que personne n'a joué, rien n'est imposé.
 */
const secondesRestantes = computed(() => {
    if (!props.tour?.premiereValidationA || !props.partie.minuteur) {
        return null;
    }

    const fin =
        new Date(props.tour.premiereValidationA).getTime() +
        props.partie.minuteur * 1000;

    return Math.max(0, Math.round((fin - maintenant.value) / 1000));
});

const minuteur = computed(() => {
    const s = secondesRestantes.value;
    if (s === null) return null;

    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
});

const forcer = () => {
    if (confirm('Résoudre le tour sans attendre les joueurs manquants ?')) {
        router.post(
            route('parties.tour.forcer', props.partie.slug),
            {},
            {
                preserveScroll: true,
            },
        );
    }
};
</script>

<template>
    <div
        v-if="tour"
        class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-stone-200 bg-stone-50 px-4 py-3 dark:border-encre-700 dark:bg-encre-800 sm:px-6"
    >
        <span class="font-serif text-sm text-stone-900 dark:text-stone-100">
            Tour {{ tour.numero }}
        </span>

        <span
            v-if="tour.statut === 'en_resolution'"
            class="flex items-center gap-2 text-sm text-amber-700 dark:text-amber-300"
        >
            <span
                class="h-2 w-2 animate-pulse rounded-full bg-amber-600"
            ></span>
            Le MJ écrit…
        </span>

        <span
            v-else-if="tour.attendus.length === 0"
            class="text-sm text-emerald-700 dark:text-emerald-300"
        >
            Tout le monde a joué.
        </span>

        <span v-else class="text-sm text-stone-600 dark:text-stone-400">
            On attend
            {{ tour.attendus.map((j) => j.name).join(', ') }}
        </span>

        <span
            v-if="minuteur"
            class="rounded bg-stone-200 px-2 py-0.5 font-mono text-xs text-stone-700 dark:bg-encre-700 dark:text-stone-300"
            :title="'Résolution automatique dans ' + minuteur"
        >
            {{ minuteur }}
        </span>

        <button
            v-if="partie.estHote && tour.attendus.length > 0"
            type="button"
            class="ml-auto rounded border border-stone-300 px-3 py-1 text-xs text-stone-700 transition hover:bg-stone-200 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
            @click="forcer"
        >
            Forcer la résolution
        </button>
    </div>
</template>

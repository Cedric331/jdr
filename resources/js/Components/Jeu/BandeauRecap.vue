<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { usePartieStore } from '@/Stores/partie';

/**
 * Le « précédemment... ».
 *
 * Il était écrit en base, payé à chaque fin de séance, et affiché nulle
 * part. Le voici, en haut du fil, replié d'un clic : une table qui reprend
 * après deux semaines le lit une fois et n'y revient plus.
 *
 * L'hôte peut aussi l'EFFACER : un récap périmé restait en tête du fil
 * pour toute la table, sans autre issue que de le replier chacun chez soi.
 * Effacer est gratuit, et en redemander un reste possible.
 */
const props = defineProps({
    recap: { type: Object, required: true },
    // Le slug de la partie et le rôle : seuls nécessaires à l'effacement,
    // absents, le bandeau reste en lecture seule.
    partie: { type: String, default: null },
    estHote: { type: Boolean, default: false },
});

const ouvert = ref(true);
const store = usePartieStore();

const effacer = () => {
    router.delete(route('parties.recap.supprimer', props.partie), {
        preserveScroll: true,
        // Le récap arrivé en direct vit dans le store : sans ce geste, il
        // survivrait à sa propre suppression jusqu'au prochain chargement.
        onSuccess: () => (store.recapRecu = null),
    });
};
</script>

<template>
    <div
        class="border-b border-amber-200 bg-amber-50/60 px-4 py-2.5 dark:border-amber-900/50 dark:bg-amber-950/25 sm:px-6"
    >
        <div class="flex w-full items-center gap-2">
            <button
                type="button"
                class="flex min-w-0 flex-1 items-center gap-2 text-left"
                :aria-expanded="ouvert"
                @click="ouvert = !ouvert"
            >
                <span
                    class="police-panneau text-xs font-semibold uppercase tracking-wide text-amber-900 dark:text-amber-300"
                >
                    {{ recap.titre }}
                </span>
                <span
                    class="ml-auto text-xs text-amber-700 dark:text-amber-400"
                >
                    {{ ouvert ? 'Replier' : 'Lire' }}
                </span>
            </button>

            <button
                v-if="estHote && partie"
                type="button"
                class="shrink-0 text-xs text-amber-700 underline decoration-dotted underline-offset-2 transition hover:text-amber-900 dark:text-amber-400 dark:hover:text-amber-200"
                title="Retire ce récapitulatif pour toute la table. Vous pourrez en demander un nouveau."
                @click="effacer"
            >
                Effacer
            </button>
        </div>

        <p
            v-if="ouvert"
            class="texte-recit largeur-lecture mt-2 whitespace-pre-wrap text-stone-700 dark:text-stone-300"
        >
            {{ recap.texte }}
        </p>
    </div>
</template>

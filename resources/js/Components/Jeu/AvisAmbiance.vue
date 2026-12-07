<script setup>
import { useAmbiance } from '@/Composables/useAmbiance';
import { usePartieStore } from '@/Stores/partie';
import { onUnmounted, ref, watch } from 'vue';

/**
 * L'avis qui dit quel décor sonore le maître du jeu vient de poser.
 *
 * Sans lui, l'ambiance serait un réglage que personne n'ouvre : elle est
 * muette par défaut, donc le joueur qui ne va pas la chercher ne saura
 * jamais qu'un orage tourne derrière la scène. L'avis nomme le décor, et
 * propose de l'allumer d'un geste.
 *
 * Même grammaire que l'avis du journal : en bas à droite, hors du fil, il
 * s'efface tout seul. Et il ne paraît qu'au CHANGEMENT : à l'ouverture de
 * la salle, le décor en cours n'est pas une nouvelle.
 */
const store = usePartieStore();
const { active } = useAmbiance();

/** Le temps de lire deux mots, pas plus : ce n'est qu'une mention. */
const DUREE = 5000;

const visible = ref(false);
const nom = ref(null);
let minuterie = null;

const montrer = (ambiance) => {
    nom.value = ambiance;
    visible.value = true;

    clearTimeout(minuterie);
    minuterie = setTimeout(() => (visible.value = false), DUREE);
};

watch(
    () => store.ambiance,
    (ambiance, precedente) => {
        // `undefined` en précédent : c'est le premier rendu, pas un
        // changement. Et le silence posé par le MJ ne s'annonce pas, il
        // s'entend (ou ne s'entend plus).
        if (precedente === undefined || !ambiance || ambiance === precedente) {
            return;
        }

        montrer(ambiance);
    },
);

const ecouter = () => {
    active.value = true;
    visible.value = false;
};

onUnmounted(() => clearTimeout(minuterie));
</script>

<template>
    <!-- Au-dessus de l'avis du journal : les deux peuvent tomber dans le
         même tour, et ils ne doivent pas se recouvrir. -->
    <div
        class="pointer-events-none fixed bottom-20 right-4 z-40 flex justify-end"
        aria-live="polite"
    >
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            leave-active-class="transition duration-300 ease-in"
            leave-to-class="translate-y-1 opacity-0"
        >
            <div
                v-if="visible && nom"
                class="police-panneau pointer-events-auto flex max-w-xs items-start gap-2.5 rounded-lg border border-parchemin-200 bg-parchemin-50/95 px-3 py-2.5 text-left shadow-lg backdrop-blur dark:border-encre-700 dark:bg-encre-800/95"
            >
                <span class="text-base leading-none" aria-hidden="true"
                    >🎵</span
                >

                <span class="min-w-0">
                    <span
                        class="mention block text-stone-500 dark:text-stone-400"
                    >
                        Ambiance sonore
                    </span>
                    <span
                        class="block truncate text-xs text-stone-800 dark:text-stone-200"
                    >
                        {{ nom }}
                    </span>

                    <!-- Le décor tourne, mais chez celui qui n'écoute pas il
                         ne fait aucun bruit : on le lui propose plutôt que
                         de le laisser deviner qu'un réglage existe. -->
                    <button
                        v-if="!active"
                        type="button"
                        class="mt-1 text-[11px] text-laiton-600 underline-offset-2 hover:underline dark:text-laiton-400"
                        @click="ecouter"
                    >
                        Écouter
                    </button>
                </span>
            </div>
        </transition>
    </div>
</template>

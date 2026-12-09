<script setup>
import axios from 'axios';
import { nextTick, ref } from 'vue';
import ToileDeCarte from '@/Components/Jeu/ToileDeCarte.vue';

/**
 * La carte du monde, dessinée par le serveur : le bouton de l'en-tête et
 * sa modale plein écran. La toile elle-même vit dans `ToileDeCarte`,
 * partagée avec l'onglet « Carte » du panneau : un seul dessin, sinon les
 * deux finiraient par diverger.
 *
 * La modale demande la carte au serveur À L'OUVERTURE : elle est à jour
 * sans recharger la salle, et une salle dont personne n'ouvre la carte ne
 * la télécharge jamais.
 */
const props = defineProps({
    partie: { type: String, required: true },
    disponible: { type: Boolean, default: false },
    monPersonnage: { type: String, default: null },
});

const ouvert = ref(false);
const carte = ref(null);
const enChargement = ref(false);
const toile = ref(null);

const ouvrir = async () => {
    ouvert.value = true;
    enChargement.value = true;

    try {
        const reponse = await axios.get(route('parties.carte', props.partie));
        carte.value = reponse.data;
    } catch {
        carte.value = null;
    } finally {
        enChargement.value = false;
    }

    // « Vous êtes ici » : si j'ai un fanion, la carte s'ouvre dessus. On
    // l'ouvre pour se situer, elle doit répondre avant qu'on la cherche.
    await nextTick();
    toile.value?.meRetrouver();
};
</script>

<template>
    <button
        v-if="disponible"
        type="button"
        class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
        title="La carte du monde, dressée au fil de l'exploration"
        @click="ouvrir"
    >
        Carte
    </button>

    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="ouvert"
                class="police-panneau fixed inset-0 z-50 flex items-center justify-center p-4"
                role="dialog"
                aria-modal="true"
                aria-label="La carte du monde"
                @keydown.esc="ouvert = false"
            >
                <div
                    class="absolute inset-0 bg-encre-950/70 backdrop-blur-[2px]"
                    @click="ouvert = false"
                ></div>

                <div
                    class="feuille grain-papier relative flex max-h-[88vh] w-full max-w-3xl flex-col p-5"
                >
                    <span
                        class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-transparent via-laiton-400 to-transparent"
                        aria-hidden="true"
                    ></span>

                    <div class="flex items-baseline justify-between gap-3">
                        <div>
                            <h2 class="titre-ouvrage text-xl">
                                La carte du monde
                            </h2>
                            <p
                                class="mt-0.5 text-xs text-stone-500 dark:text-stone-400"
                            >
                                Dressée au fil de l'exploration : elle ne porte
                                que ce que la compagnie sait.
                            </p>
                        </div>

                        <button
                            type="button"
                            class="rounded p-1 text-stone-400 transition hover:text-stone-800 dark:text-stone-500 dark:hover:text-stone-200"
                            aria-label="Fermer la carte"
                            @click="ouvert = false"
                        >
                            <svg
                                class="h-4 w-4"
                                viewBox="0 0 20 20"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.5"
                                stroke-linecap="round"
                                aria-hidden="true"
                            >
                                <path d="M5 5l10 10M15 5L5 15" />
                            </svg>
                        </button>
                    </div>

                    <ToileDeCarte
                        ref="toile"
                        :carte="carte"
                        :en-chargement="enChargement"
                        :mon-personnage="monPersonnage"
                    />
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

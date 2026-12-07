<script setup>
import ChoixDeNotifications from '@/Components/ChoixDeNotifications.vue';
import ModaleDeReglages from '@/Components/Jeu/ModaleDeReglages.vue';
import axios from 'axios';
import { computed, ref, watch } from 'vue';

/**
 * La cloche d'une table, dans le registre.
 *
 * Le compte donne la règle générale, la table l'affine : on peut suivre
 * une campagne de près et en laisser une autre vivre sans rien recevoir.
 * Tout est coché quand on rejoint : être prévenu de ce qui se passe à sa
 * table ne doit demander aucun geste.
 *
 * Le réglage n'appartient qu'à soi, hôte ou non : il n'y a aucun chemin
 * vers les préférences d'un autre.
 */
const props = defineProps({
    partie: { type: Object, required: true },
    /** `[{ cle, libelle, aide }]`, servi par le serveur. */
    familles: { type: Array, required: true },
    /** Le réglage du compte : ce qu'il coupe, la table ne le rallume pas. */
    choixDuCompte: { type: Object, default: () => ({}) },
});

const ouverte = ref(false);
const valeurs = ref({ ...(props.partie.notifications ?? {}) });
const enregistre = ref(false);

let minuterie = null;

watch(valeurs, (notifications) => {
    axios
        .patch(route('parties.notifications', props.partie.slug), {
            notifications,
        })
        .then(() => {
            enregistre.value = true;

            clearTimeout(minuterie);
            minuterie = setTimeout(() => (enregistre.value = false), 2000);
        })
        .catch(() => {});
});

/** Une famille coupée au compte ne se rallume pas depuis une table. */
const verrous = computed(() =>
    Object.fromEntries(
        props.familles.map((f) => [
            f.cle,
            props.choixDuCompte[f.cle] === false,
        ]),
    ),
);

/** La cloche est barrée dès qu'un courriel de cette table est coupé. */
const toutRecu = computed(() =>
    props.familles.every(
        (f) => valeurs.value[f.cle] !== false && !verrous.value[f.cle],
    ),
);
</script>

<template>
    <button
        type="button"
        class="rounded border border-parchemin-200 bg-parchemin-50/80 px-2 py-1 text-stone-500 transition hover:border-laiton-400 hover:text-laiton-600 dark:border-encre-700 dark:bg-encre-900/70 dark:text-stone-500 dark:hover:border-laiton-500 dark:hover:text-laiton-400"
        :aria-label="`Notifications de « ${partie.titre} »`"
        :title="
            toutRecu
                ? 'Notifications de cette partie'
                : 'Certaines notifications de cette partie sont coupées'
        "
        @click.stop.prevent="ouverte = true"
    >
        <svg
            class="h-3.5 w-3.5"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.7"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
        >
            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9" />
            <path d="M13.7 21a2 2 0 0 1-3.4 0" />
            <!-- Barrée : on voit d'un coup d'œil, sur le registre entier,
                 quelle table ne vous écrira pas. -->
            <path v-if="!toutRecu" d="M3 3l18 18" />
        </svg>
    </button>

    <ModaleDeReglages
        :ouverte="ouverte"
        :titre="partie.titre"
        chapeau="Les courriels que cette table vous enverra. Ce réglage ne vaut que pour vous : les autres joueurs gardent les leurs."
        @fermer="ouverte = false"
    >
        <div class="mt-5">
            <ChoixDeNotifications
                v-model="valeurs"
                :familles="familles"
                :verrous="verrous"
            />
        </div>

        <p
            class="mt-4 h-4 text-xs text-lierre-600 transition dark:text-lierre-400"
            :class="enregistre ? 'opacity-100' : 'opacity-0'"
            aria-live="polite"
        >
            Enregistré.
        </p>

        <p
            class="mt-2 border-t border-parchemin-200 pt-3 text-xs leading-relaxed text-stone-500 dark:border-encre-700 dark:text-stone-400"
        >
            L'avertissement avant la suppression de cette partie part toujours :
            c'est le seul délai pour emporter vos données.
        </p>
    </ModaleDeReglages>
</template>

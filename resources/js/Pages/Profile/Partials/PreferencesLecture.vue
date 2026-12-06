<script setup>
import {
    LARGEURS_FIL,
    POLICES,
    useConfortDeLecture,
} from '@/Composables/useConfortDeLecture';
import { useTheme } from '@/Composables/useTheme';
import { computed } from 'vue';

/**
 * Les réglages de lecture, depuis le compte et plus seulement en salle.
 *
 * Ils étaient déjà communs à toutes les parties : le navigateur les garde,
 * pas la partie. Ce qui manquait, c'était un endroit pour les poser avant
 * de jouer, sans attendre d'être devant le fil. L'aperçu remplace la
 * salle : on voit ce qu'on change, c'est lui le texte de démonstration.
 *
 * Le composable est le même que celui du panneau Affichage de la salle,
 * et c'est le point important : deux écrans qui écriraient chacun leur
 * version du réglage finiraient par se contredire.
 */
const { choix, definir } = useTheme();

const {
    taille,
    tailleMin,
    tailleMax,
    largeurFil,
    policeRecit,
    policePanneau,
    agrandir,
    reduire,
    toutReinitialiser,
    auxValeursParDefaut,
} = useConfortDeLecture();

const THEMES = [
    { valeur: 'clair', libelle: 'Clair' },
    { valeur: 'sombre', libelle: 'Sombre' },
    { valeur: 'systeme', libelle: 'Système' },
];

const pileDe = (id) => (POLICES.find((p) => p.id === id) ?? POLICES[0]).pile;

/** L'aperçu lit les mêmes valeurs que la salle lira. */
const styleApercu = computed(() => ({
    fontFamily: pileDe(policeRecit.value),
    fontSize: `${taille.value}px`,
    maxWidth: largeurFil.value === 'none' ? 'none' : largeurFil.value,
}));

const stylePanneau = computed(() => ({
    fontFamily: pileDe(policePanneau.value),
}));
</script>

<template>
    <section>
        <header>
            <p class="mention">Lecture et thème</p>
            <h2 class="titre-ouvrage mt-1 text-lg">Le confort des yeux</h2>

            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">
                Ces réglages s'appliquent à toutes vos parties, et la salle de
                jeu les reprend tels quels. Ils sont gardés dans ce navigateur :
                le texte, lui, reste le même pour toute la table.
            </p>
        </header>

        <div class="mt-7 grid gap-6 sm:grid-cols-2">
            <!-- Le thème -->
            <div>
                <p
                    id="choix-du-theme"
                    class="text-sm font-medium text-stone-800 dark:text-stone-200"
                >
                    Thème
                </p>
                <div
                    class="mt-2 inline-flex overflow-hidden rounded-md border border-parchemin-300 dark:border-encre-700"
                    role="radiogroup"
                    aria-labelledby="choix-du-theme"
                >
                    <button
                        v-for="theme in THEMES"
                        :key="theme.valeur"
                        type="button"
                        role="radio"
                        :aria-checked="choix === theme.valeur"
                        class="px-4 py-1.5 text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-amber-500"
                        :class="
                            choix === theme.valeur
                                ? 'bg-laiton-500 font-medium text-parchemin-50 dark:bg-laiton-400 dark:text-encre-950'
                                : 'bg-parchemin-50 text-stone-600 hover:bg-parchemin-100 dark:bg-encre-800 dark:text-stone-400 dark:hover:bg-encre-700'
                        "
                        @click="definir(theme.valeur)"
                    >
                        {{ theme.libelle }}
                    </button>
                </div>
            </div>

            <!-- La taille du récit -->
            <div>
                <p
                    id="taille-du-recit"
                    class="text-sm font-medium text-stone-800 dark:text-stone-200"
                >
                    Taille du récit
                </p>
                <div
                    class="mt-2 inline-flex items-center overflow-hidden rounded-md border border-parchemin-300 dark:border-encre-700"
                    aria-labelledby="taille-du-recit"
                >
                    <button
                        type="button"
                        class="px-4 py-1.5 text-sm text-stone-600 transition hover:bg-parchemin-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-amber-500 disabled:opacity-40 dark:text-stone-400 dark:hover:bg-encre-700"
                        :disabled="taille <= tailleMin"
                        aria-label="Réduire le texte"
                        @click="reduire"
                    >
                        −
                    </button>
                    <span
                        class="min-w-[4.5rem] border-x border-parchemin-300 px-3 py-1.5 text-center text-sm tabular-nums text-stone-800 dark:border-encre-700 dark:text-stone-200"
                    >
                        {{ taille }} px
                    </span>
                    <button
                        type="button"
                        class="px-4 py-1.5 text-sm text-stone-600 transition hover:bg-parchemin-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-amber-500 disabled:opacity-40 dark:text-stone-400 dark:hover:bg-encre-700"
                        :disabled="taille >= tailleMax"
                        aria-label="Agrandir le texte"
                        @click="agrandir"
                    >
                        +
                    </button>
                </div>
            </div>

            <!-- La largeur de lecture -->
            <div>
                <p
                    id="largeur-de-lecture"
                    class="text-sm font-medium text-stone-800 dark:text-stone-200"
                >
                    Largeur de lecture
                </p>
                <div
                    class="mt-2 inline-flex overflow-hidden rounded-md border border-parchemin-300 dark:border-encre-700"
                    role="radiogroup"
                    aria-labelledby="largeur-de-lecture"
                >
                    <button
                        v-for="largeur in LARGEURS_FIL"
                        :key="largeur.valeur"
                        type="button"
                        role="radio"
                        :aria-checked="largeurFil === largeur.valeur"
                        class="px-3 py-1.5 text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-amber-500"
                        :class="
                            largeurFil === largeur.valeur
                                ? 'bg-laiton-500 font-medium text-parchemin-50 dark:bg-laiton-400 dark:text-encre-950'
                                : 'bg-parchemin-50 text-stone-600 hover:bg-parchemin-100 dark:bg-encre-800 dark:text-stone-400 dark:hover:bg-encre-700'
                        "
                        @click="largeurFil = largeur.valeur"
                    >
                        {{ largeur.libelle }}
                    </button>
                </div>
            </div>

            <!-- Les deux polices -->
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label
                        for="police-recit"
                        class="text-sm font-medium text-stone-800 dark:text-stone-200"
                    >
                        Police du récit
                    </label>
                    <select
                        id="police-recit"
                        v-model="policeRecit"
                        class="mt-2 block w-full rounded-md border-parchemin-300 bg-parchemin-50 text-sm text-stone-800 focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-800 dark:text-stone-200"
                    >
                        <option
                            v-for="police in POLICES"
                            :key="police.id"
                            :value="police.id"
                        >
                            {{ police.libelle }}
                        </option>
                    </select>
                </div>
                <div>
                    <label
                        for="police-panneau"
                        class="text-sm font-medium text-stone-800 dark:text-stone-200"
                    >
                        Police des fiches
                    </label>
                    <select
                        id="police-panneau"
                        v-model="policePanneau"
                        class="mt-2 block w-full rounded-md border-parchemin-300 bg-parchemin-50 text-sm text-stone-800 focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-800 dark:text-stone-200"
                    >
                        <option
                            v-for="police in POLICES"
                            :key="police.id"
                            :value="police.id"
                        >
                            {{ police.libelle }}
                        </option>
                    </select>
                </div>
            </div>
        </div>

        <!-- L'aperçu : c'est lui qui remplace « allez voir en salle ». -->
        <div
            class="mt-7 rounded-md border border-parchemin-300 bg-parchemin-100/60 p-5 dark:border-encre-700 dark:bg-encre-900/60"
        >
            <p class="mention">Aperçu</p>
            <p
                class="apercu-recit mx-auto mt-3 leading-relaxed text-stone-800 dark:text-stone-300"
                :style="styleApercu"
            >
                La neige tient aux carreaux, et la salle commune sent la cire
                chaude et le pain. Près de l'âtre, un voyageur replie une carte,
                un peu trop vite pour un homme qui n'aurait rien à cacher.
            </p>
            <p
                class="mx-auto mt-3 text-xs text-stone-500 dark:text-stone-400"
                :style="{ ...stylePanneau, maxWidth: styleApercu.maxWidth }"
            >
                Défense 15 · Initiative +2 · Points de vie 18/22, la fiche et
                les panneaux parlent dans cette police.
            </p>
        </div>

        <div class="mt-5 flex items-center justify-between gap-4">
            <p class="text-xs text-stone-500 dark:text-stone-500">
                Chaque changement est enregistré aussitôt, dans ce navigateur.
            </p>
            <button
                v-if="!auxValeursParDefaut"
                type="button"
                class="rounded text-sm text-stone-500 underline underline-offset-2 transition hover:text-stone-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 dark:text-stone-400 dark:hover:text-stone-200"
                @click="toutReinitialiser"
            >
                Revenir aux réglages d'origine
            </button>
        </div>
    </section>
</template>

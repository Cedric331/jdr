<script setup>
import { useTheme } from '@/Composables/useTheme';

/**
 * Le thème, réglable depuis le compte et plus seulement depuis la barre.
 *
 * La bascule de la barre alterne clair et sombre ; ici vivent les trois
 * états, « système » compris, que la bascule ne sait pas dire. Le choix
 * est gardé dans le navigateur : c'est une préférence d'affichage, pas une
 * donnée de compte, et c'est écrit pour que personne ne le cherche sur un
 * autre appareil.
 */
const { choix, definir } = useTheme();

const THEMES = [
    { valeur: 'clair', libelle: 'Clair' },
    { valeur: 'sombre', libelle: 'Sombre' },
    { valeur: 'systeme', libelle: 'Système' },
];
</script>

<template>
    <section>
        <header>
            <p class="mention">Lecture et thème</p>
            <h2 class="titre-ouvrage mt-1 text-lg">Le confort des yeux</h2>

            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">
                Des préférences d'affichage, gardées dans ce navigateur : le
                texte reste le même pour toute la table.
            </p>
        </header>

        <div class="mt-5">
            <p
                class="text-sm font-medium text-stone-800 dark:text-stone-200"
                id="choix-du-theme"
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

        <p class="mt-5 text-sm text-stone-500 dark:text-stone-500">
            La taille du récit, la largeur de lecture et les polices se règlent
            dans la salle de jeu, panneau « Affichage » : c'est là qu'on voit ce
            qu'on change.
        </p>
    </section>
</template>

<script setup>
import { ref } from 'vue';

const CLE = 'jdr.aide_lue';

/**
 * Les quelques phrases qui manquent à quelqu'un qui arrive.
 *
 * Le jeu se joue AU TOUR DE TABLE, ce qui ne se devine pas : on écrit, on
 * valide, et le MJ ne répond qu'une fois tout le monde prêt. Sans
 * explication, le premier tour ressemble à une interface en panne.
 *
 * Refermée une fois, elle ne revient pas.
 */
const vue = ref(localStorage.getItem(CLE) === '1');

const fermer = () => {
    vue.value = true;
    localStorage.setItem(CLE, '1');
};
</script>

<template>
    <aside
        v-if="!vue"
        class="animate-apparait border-b border-parchemin-200 bg-parchemin-50 px-4 py-4 dark:border-encre-700 dark:bg-encre-800 sm:px-6"
    >
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2
                    class="font-serif text-sm text-stone-900 dark:text-stone-100"
                >
                    Comment se joue un tour
                </h2>

                <ol
                    class="mt-2 space-y-1 text-xs leading-relaxed text-stone-600 dark:text-stone-400"
                >
                    <li>
                        <strong class="text-stone-800 dark:text-stone-200"
                            >1.</strong
                        >
                        Décrivez ce que fait votre personnage, et envoyez. Vous
                        pouvez écrire plusieurs fois.
                    </li>
                    <li>
                        <strong class="text-stone-800 dark:text-stone-200"
                            >2.</strong
                        >
                        Cliquez sur <em>Valider mon tour</em> quand vous avez
                        fini.
                    </li>
                    <li>
                        <strong class="text-stone-800 dark:text-stone-200"
                            >3.</strong
                        >
                        Le maître du jeu répond une fois que tout le monde a
                        validé, en un seul récit, qui tient compte de toutes les
                        actions.
                    </li>
                </ol>

                <!-- La transparence du règlement IA : un joueur qui entre
                     par un lien d'invitation ne voit jamais l'accueil, cet
                     écran est le premier qui peut le lui dire. -->
                <p class="mt-2 text-xs text-stone-500 dark:text-stone-400">
                    Le maître du jeu est une
                    <strong>intelligence artificielle</strong> : il décrit,
                    arbitre et se souvient, mais ses récits sont de la fiction,
                    et les dés sont toujours tirés par le serveur.
                </p>

                <p class="mt-2 text-xs text-stone-500 dark:text-stone-400">
                    Trois canaux : <strong>Public</strong> est vu de tous,
                    <strong>Privé au MJ</strong> sert aux actions discrètes et
                    aux questions de règle, <strong>Hors-jeu</strong> reste
                    entre joueurs et n'est jamais lu par le MJ.
                </p>
            </div>

            <button
                type="button"
                class="shrink-0 rounded-md px-2 py-1 text-xs text-stone-500 transition hover:bg-parchemin-100 hover:text-stone-800 dark:text-stone-400 dark:hover:bg-encre-700 dark:hover:text-stone-200"
                @click="fermer"
            >
                J'ai compris
            </button>
        </div>
    </aside>
</template>

<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

/**
 * La partie est close, et chacun décide de ce qu'il en laisse au monde.
 *
 * Les règles (section 12) demandent l'accord du joueur avant d'inscrire
 * quoi que ce soit à la Chronique : c'est son personnage, et ce qui s'y
 * inscrit sera relu par des tables qu'il ne connaît pas, dans des parties
 * auxquelles il ne jouera peut-être pas.
 *
 * L'entrée est toujours la SIENNE : le serveur la cherche sur l'identifiant
 * de celui qui demande, il n'existe aucun chemin vers celle d'un autre.
 */
const props = defineProps({
    partie: { type: Object, required: true },
    chronique: { type: Object, default: null },
});

const enCours = ref(false);

const repondre = (confirme) =>
    router.post(
        route('parties.chronique', props.partie.slug),
        { confirme },
        {
            preserveScroll: true,
            onStart: () => (enCours.value = true),
            onFinish: () => (enCours.value = false),
        },
    );
</script>

<template>
    <div
        class="border-t border-parchemin-200 bg-parchemin-100 px-4 py-4 dark:border-encre-700 dark:bg-encre-800 sm:px-6"
    >
        <p class="mention police-panneau">L'histoire est finie</p>

        <!-- Rien à confirmer : soit le personnage n'a pas d'entrée, soit
             elle est déjà tranchée. On ne redemande pas. -->
        <p
            v-if="!chronique"
            class="texte-fiche mt-1 text-stone-600 dark:text-stone-400"
        >
            Cette partie est close. Son fil reste lisible, et rien ne s'y
            ajoutera.
        </p>

        <template v-else-if="chronique.confirmee">
            <p class="texte-fiche mt-1 text-stone-600 dark:text-stone-400">
                {{ chronique.nom }} est entré dans la Chronique du monde. Les
                prochaines parties s'en souviendront.
            </p>
            <blockquote
                class="texte-fiche mt-2 border-l-2 border-amber-600 pl-3 italic text-stone-700 dark:text-stone-300"
            >
                {{ chronique.faits }}
                <span v-if="chronique.changements">
                    {{ chronique.changements }}
                </span>
            </blockquote>
        </template>

        <template v-else>
            <p class="texte-fiche mt-1 text-stone-600 dark:text-stone-400">
                Voici ce que le monde garderait de {{ chronique.nom }}. Rien n'y
                entrera sans votre accord, et ce qui y entre devient vrai pour
                les parties suivantes, même avec d'autres joueurs.
            </p>

            <blockquote
                class="texte-fiche mt-2 border-l-2 border-parchemin-200 pl-3 italic text-stone-700 dark:border-encre-700 dark:text-stone-300"
            >
                {{ chronique.faits }}
                <span v-if="chronique.changements">
                    {{ chronique.changements }}
                </span>
                <span class="not-italic text-stone-400 dark:text-stone-500">
                    ({{ chronique.sort }})
                </span>
            </blockquote>

            <div class="mt-3 flex flex-wrap gap-2">
                <button
                    type="button"
                    class="rounded-md bg-stone-800 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-stone-700 disabled:opacity-50 dark:bg-parchemin-100 dark:text-encre-900 dark:hover:bg-parchemin-50"
                    :disabled="enCours"
                    title="Le texte ci-dessus devient une légende du monde : les prochaines parties pourront y faire référence."
                    @click="repondre(true)"
                >
                    Inscrire à la Chronique
                </button>
                <button
                    type="button"
                    class="rounded-md border border-parchemin-200 px-3 py-1.5 text-xs text-stone-700 transition hover:bg-parchemin-100 disabled:opacity-50 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                    :disabled="enCours"
                    title="Le texte ci-dessus est effacé : votre personnage ne laisse aucune trace hors de cette table."
                    @click="repondre(false)"
                >
                    Garder son histoire à cette table
                </button>
            </div>

            <!-- Ce que chaque bouton FAIT, dit avant de cliquer : la
                 Chronique est partagée entre parties, et refuser efface.
                 Un choix qu'on découvre après coup n'est pas un choix. -->
            <p
                class="texte-fiche mt-2 text-xs text-stone-500 dark:text-stone-400"
            >
                <strong>Inscrire</strong> publie ce récit dans la Chronique du
                monde, l'histoire commune que toutes les tables peuvent lire et
                dont les prochaines parties héritent.
                <strong>Garder</strong> l'efface : {{ chronique.nom }} ne vivra
                que dans le fil de cette table, et ce choix ne se repropose pas.
            </p>
        </template>

        <!-- Le souvenir qu'on emporte : l'histoire reliée, prête pour le
             papier, et ses données en un fichier. Hors de la chaîne
             v-if/v-else : ces liens valent dans tous les cas. -->
        <p class="texte-fiche mt-3 flex flex-wrap gap-x-4 gap-y-1">
            <a
                :href="route('parties.livre', partie.slug)"
                target="_blank"
                rel="noopener"
                class="font-medium text-laiton-600 underline decoration-dotted underline-offset-2 transition hover:text-laiton-500 dark:text-laiton-400 dark:hover:text-laiton-300"
            >
                Relier le livre de la campagne
            </a>
            <a
                :href="route('parties.export', partie.slug)"
                class="text-stone-500 underline decoration-dotted underline-offset-2 transition hover:text-laiton-600 dark:text-stone-400 dark:hover:text-laiton-400"
            >
                Exporter mes données
            </a>
        </p>
    </div>
</template>

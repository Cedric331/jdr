<script setup>
import { computed, ref, watch } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { useDictee } from '@/Composables/useDictee';

const props = defineProps({
    partie: Object,
    tour: Object,
});

const CANAUX = [
    {
        valeur: 'public',
        libelle: 'Public',
        aide: 'Vu de toute la table.',
    },
    {
        valeur: 'prive_mj',
        libelle: 'Privé au MJ',
        aide: 'Seul le MJ le lit. Pour une action discrète ou une question de règle.',
    },
    {
        valeur: 'hors_jeu',
        libelle: 'Hors-jeu',
        aide: "Entre joueurs. N'est jamais envoyé au MJ, et le temps du jeu ne bouge pas.",
    },
];

const form = useForm({
    contenu: '',
    canal: 'public',
    hors_fiction: false,
});

const canalActif = computed(() => CANAUX.find((c) => c.valeur === form.canal));

const peutEcrire = computed(
    () => props.tour?.statut === 'ouvert' || form.canal === 'hors_jeu',
);

// Dictée : le texte reconnu s'ajoute à la saisie, mais n'est JAMAIS
// envoyé tout seul. Le joueur relit et valide, une phrase mal comprise ne
// doit pas partir à la table.
//
// Il s'écrit DANS le champ au fil de la parole, et non dans une ligne à
// part : on voit sa phrase se former là où on la corrigera, qui est le
// seul endroit qui compte. `socle` retient ce qui était déjà écrit plus
// les segments confirmés ; le provisoire s'affiche par-dessus et sera
// remplacé par sa version définitive.
let socle = '';

const {
    supportee,
    enEcoute,
    transcriptionPartielle,
    erreur,
    basculer,
    arreter,
} = useDictee({
    surTexteFinal: (texte) => {
        socle = socle.trim() === '' ? texte : `${socle} ${texte}`;
        form.contenu = socle;
    },
});

watch(enEcoute, (actif) => {
    if (actif) socle = form.contenu;
});

watch(transcriptionPartielle, (partiel) => {
    if (!enEcoute.value) return;

    form.contenu = (socle + ' ' + partiel).trim();
});

/**
 * Ai-je écrit quelque chose ce tour-ci sans avoir validé ?
 *
 * C'est le point de confusion n°1 de l'interface : on écrit, on envoie, et
 * il ne se passe rien, parce que le MJ attend que TOUT LE MONDE ait
 * validé. Sans ce rappel, un nouveau joueur reste devant un écran immobile
 * sans comprendre ce qu'on attend de lui.
 */
const jAiEcritCeTour = ref(false);

/**
 * Ai-je parlé ce tour-ci ?
 *
 * Le serveur fait foi, pour que l'état survive à un rechargement, mais le
 * drapeau local prend le relais aussitôt après un envoi : le bouton
 * s'active sans attendre le prochain aller-retour.
 */
const jAiParle = computed(
    () => props.tour?.jAiEcrit === true || jAiEcritCeTour.value,
);

watch(
    () => props.tour?.id,
    () => (jAiEcritCeTour.value = false),
);

const envoyer = () => {
    if (form.contenu.trim() === '') return;

    form.post(route('parties.messages.store', props.partie.slug), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('contenu');
            jAiEcritCeTour.value = true;
        },
    });
};

const action = (nom) =>
    router.post(
        route(`parties.tour.${nom}`, props.partie.slug),
        {},
        {
            preserveScroll: true,
        },
    );

const jAiJoue = computed(
    () =>
        props.tour?.monStatut === 'valide' || props.tour?.monStatut === 'passe',
);
</script>

<template>
    <div
        class="border-t border-stone-200 bg-white px-4 py-3 dark:border-encre-700 dark:bg-encre-800 sm:px-6"
    >
        <div class="mb-2 flex flex-wrap items-center gap-2">
            <button
                v-for="canal in CANAUX"
                :key="canal.valeur"
                type="button"
                class="rounded-full px-3 py-1 text-xs transition"
                :class="
                    form.canal === canal.valeur
                        ? 'bg-stone-800 text-white dark:bg-stone-100 dark:text-encre-900 dark:hover:bg-white'
                        : 'bg-stone-100 text-stone-600 hover:bg-stone-200 dark:bg-encre-700 dark:text-stone-300 dark:hover:bg-encre-800'
                "
                @click="form.canal = canal.valeur"
            >
                {{ canal.libelle }}
            </button>

            <label
                v-if="form.canal === 'prive_mj'"
                class="ml-1 flex items-center gap-1.5 text-xs text-stone-600 dark:text-stone-400"
            >
                <input
                    v-model="form.hors_fiction"
                    type="checkbox"
                    class="rounded border-stone-300 text-amber-600 focus:ring-amber-500 dark:border-encre-700"
                />
                Question de règle (hors-fiction)
            </label>
        </div>

        <p class="mb-2 text-xs text-stone-500 dark:text-stone-400">
            {{ canalActif.aide }}
        </p>

        <form @submit.prevent="envoyer">
            <div class="relative">
                <textarea
                    v-model="form.contenu"
                    rows="4"
                    :disabled="!peutEcrire"
                    class="block max-h-80 min-h-[5.5rem] w-full resize-y rounded-md border-stone-300 text-[15px] shadow-sm focus:border-amber-500 focus:ring-amber-500 disabled:bg-stone-50 disabled:text-stone-400 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200 dark:placeholder:text-stone-500"
                    :placeholder="
                        peutEcrire
                            ? 'Que fais-tu ?'
                            : 'Le tour est en cours de résolution.'
                    "
                    @keydown.enter.exact.prevent="envoyer"
                ></textarea>

                <button
                    v-if="supportee"
                    type="button"
                    :disabled="!peutEcrire"
                    class="absolute bottom-2 right-2 flex h-9 w-9 items-center justify-center rounded-full border transition disabled:opacity-30"
                    :class="
                        enEcoute
                            ? 'animate-pulse border-red-300 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300'
                            : 'border-stone-300 bg-white text-stone-500 hover:bg-stone-50 dark:border-encre-700 dark:bg-encre-800 dark:text-stone-400 dark:hover:bg-encre-700'
                    "
                    :title="
                        enEcoute
                            ? 'Terminer la dictée'
                            : 'Dicter mon action, le micro restera ouvert jusqu\'à ce que vous le refermiez'
                    "
                    :aria-pressed="enEcoute"
                    @click="basculer"
                >
                    <svg
                        class="h-4 w-4"
                        viewBox="0 0 20 20"
                        fill="currentColor"
                        aria-hidden="true"
                    >
                        <path
                            d="M10 2a2.5 2.5 0 0 0-2.5 2.5v5a2.5 2.5 0 0 0 5 0v-5A2.5 2.5 0 0 0 10 2Z"
                        />
                        <path
                            d="M5 9a.75.75 0 0 1 1.5 0 3.5 3.5 0 1 0 7 0 .75.75 0 0 1 1.5 0 5 5 0 0 1-4.25 4.95V16h2a.75.75 0 0 1 0 1.5h-5.5a.75.75 0 0 1 0-1.5h2v-2.05A5 5 0 0 1 5 9Z"
                        />
                    </svg>
                    <span class="sr-only">Dicter mon action</span>
                </button>
            </div>

            <!-- Le micro ne se referme que sur un second clic : on le dit,
                 sinon un silence pour réfléchir donne l'impression d'un
                 plantage. -->
            <p
                v-if="enEcoute"
                class="mt-1 flex flex-wrap items-center gap-x-2 text-xs italic text-stone-500 dark:text-stone-400"
                aria-live="polite"
            >
                <!-- Le texte reconnu s'écrit dans le champ, pas ici : on
                     voit sa phrase se former là où on la corrigera. -->
                <span>
                    Je vous écoute. Prenez le temps de réfléchir, le micro reste
                    ouvert.
                </span>
                <button
                    type="button"
                    class="rounded border border-stone-300 px-2 py-0.5 text-xs not-italic text-stone-600 transition hover:bg-stone-100 dark:border-encre-700 dark:text-stone-400 dark:hover:bg-encre-700"
                    @click="arreter"
                >
                    Terminer
                </button>
            </p>

            <p
                v-if="erreur"
                class="mt-1 text-xs text-amber-700 dark:text-amber-300"
            >
                {{ erreur }}
            </p>

            <p
                v-if="form.errors.contenu"
                class="mt-1 text-xs text-red-600 dark:text-red-400"
            >
                {{ form.errors.contenu }}
            </p>

            <!-- Le rappel qui manquait : écrire ne suffit pas, il faut
                 dire qu'on a fini. -->
            <p
                v-if="jAiEcritCeTour && !jAiJoue && peutEcrire"
                class="mt-2 animate-apparait rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200"
            >
                Votre action est postée. Vous pouvez en écrire d'autres, puis
                <strong>valider votre tour</strong> : le MJ attend que tout le
                monde ait fini avant de résoudre.
            </p>

            <div class="mt-2 flex flex-wrap items-center gap-2">
                <button
                    type="submit"
                    :disabled="form.processing || !peutEcrire"
                    class="rounded-md bg-stone-800 px-4 py-2 text-sm text-white transition hover:bg-stone-700 disabled:cursor-not-allowed disabled:opacity-40 dark:bg-stone-100 dark:text-encre-900 dark:hover:bg-white"
                >
                    Envoyer
                </button>

                <!-- Valider n'a de sens qu'après avoir parlé : le bouton
                     reste inerte tant que rien n'a été écrit ce tour-ci. -->
                <button
                    v-if="!jAiJoue"
                    type="button"
                    :disabled="!jAiParle || !peutEcrire"
                    class="rounded-md bg-amber-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-amber-500 disabled:cursor-not-allowed disabled:opacity-40 dark:bg-amber-700 dark:hover:bg-amber-600"
                    :title="
                        jAiParle
                            ? 'Le MJ résoudra le tour quand tout le monde aura validé'
                            : 'Écrivez d\'abord ce que fait votre personnage'
                    "
                    @click="action('valider')"
                >
                    Valider mon tour
                </button>

                <button
                    v-else
                    type="button"
                    class="rounded-md border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm text-emerald-800 transition hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300 dark:hover:bg-emerald-900/50"
                    @click="action('devalider')"
                >
                    Validé, revenir en arrière
                </button>
            </div>
        </form>
    </div>
</template>

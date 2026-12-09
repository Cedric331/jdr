<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useForm, router, usePage } from '@inertiajs/vue3';
import TableDuTour from '@/Components/Jeu/TableDuTour.vue';
import { useDictee } from '@/Composables/useDictee';
import DeQuiRoule from '@/Components/Jeu/DeQuiRoule.vue';
import ModaleDeConfirmation from '@/Components/ModaleDeConfirmation.vue';
import { useConfirmation } from '@/Composables/useConfirmation';

const props = defineProps({
    partie: Object,
    tour: Object,

    /**
     * Sans personnage, on ne peut rien faire dans la fiction.
     *
     * « Envoyer » et « Valider mon tour » s'affichaient dès l'entrée dans
     * la salle, avant même la création du personnage : des gestes sans
     * effet, que le serveur refusait de toute façon.
     */
    aUneFiche: { type: Boolean, default: false },

    /**
     * Le statut de MON personnage. Mort ou perdu, il ne joue plus : la
     * fiction se ferme, la messagerie reste, et on le dit plutôt que de
     * laisser un composeur qui échoue en silence.
     */
    monStatut: { type: String, default: null },

    /** La table, pour savoir s'il y a quelqu'un à qui écrire. */
    joueurs: { type: Array, default: () => [] },
});

/**
 * Mon personnage est mort ou perdu dans l'Ombre : la partie continue avec
 * les survivants, moi je lis, et la messagerie me reste ouverte.
 */
const personnageDisparu = computed(
    () => props.aUneFiche && props.monStatut && props.monStatut !== 'vivant',
);

/**
 * Les canaux disponibles, qui dépendent du moment et de la table.
 *
 * Pendant la mise en place, le MJ n'écoute pas encore : seule la messagerie
 * a un sens, et le serveur refuse déjà le reste. Sans personnage, la
 * fiction est fermée mais la messagerie reste ouverte : on peut avoir
 * quelque chose à dire aux autres avant d'avoir une fiche.
 *
 * Et seul, il n'y a personne à qui écrire : le canal disparaît plutôt que
 * de proposer un monologue.
 */
const canaux = computed(() => {
    const disponibles = [];

    if (
        !props.partie.enMiseEnPlace &&
        props.aUneFiche &&
        !personnageDisparu.value
    ) {
        disponibles.push(
            {
                valeur: 'public',
                libelle: 'Public',
                aide: 'Vu de toute la table.',
                invite: 'Que fais-tu ?',
                bouton: 'Envoyer à la table',
                fond: 'bg-white dark:bg-encre-900',
            },
            {
                valeur: 'prive_mj',
                libelle: 'Privé au MJ',
                aide: 'Seul le MJ le lit. Pour une action discrète ou une question de règle.',
                invite: 'Ce que vous faites sans que les autres le voient, ou une question de règle.',
                bouton: 'Envoyer au MJ',
                fond: 'bg-laiton-300/20 dark:bg-laiton-700/15',
            },
        );
    }

    if (props.joueurs.length > 1) {
        disponibles.push({
            valeur: 'hors_jeu',
            libelle: 'Messagerie',
            aide: "Entre joueurs, hors-jeu. N'est jamais envoyé au MJ, et le temps du jeu ne bouge pas.",
            invite:
                props.joueurs.length === 2
                    ? "Votre message à l'autre joueur."
                    : 'Votre message aux autres joueurs.',
            bouton: 'Envoyer aux joueurs',
            fond: 'bg-lierre-100/50 dark:bg-lierre-700/15',
        });
    }

    return disponibles;
});

const form = useForm({
    contenu: '',
    canal: 'public',
    hors_fiction: false,
});

const canalActif = computed(
    () => canaux.value.find((c) => c.valeur === form.canal) ?? canaux.value[0],
);

/**
 * Un brouillon PAR CANAL.
 *
 * Le champ était unique : un texte commencé en public suivait le joueur
 * dans le privé au MJ, et réciproquement. Ce n'est pas qu'une gêne, c'est
 * le genre d'accident qu'on ne rattrape pas : une action qu'on voulait
 * discrète part à toute la table, ou l'inverse, et il suffit d'avoir
 * changé d'onglet avant d'appuyer sur Envoyer.
 *
 * Les trois canaux ne disent pas la même chose et n'ont pas le même
 * destinataire. Ils n'ont donc pas à partager une feuille.
 */
const brouillons = reactive({});

watch(
    () => form.canal,
    (nouveau, ancien) => {
        if (ancien !== undefined && ancien !== nouveau) {
            brouillons[ancien] = form.contenu;
        }

        form.contenu = brouillons[nouveau] ?? '';
    },
);

/**
 * Le canal choisi peut disparaître sous les pieds du joueur : la partie se
 * lance, son personnage arrive, le dernier voisin s'en va. On retombe alors
 * sur le premier canal encore ouvert, plutôt que sur un formulaire qui
 * posterait dans le vide.
 */
watch(
    canaux,
    (liste) => {
        if (liste.length === 0) return;

        if (!liste.some((c) => c.valeur === form.canal)) {
            form.canal = liste[0].valeur;
        }
    },
    { immediate: true },
);

/**
 * Ai-je encore la parole dans la fiction ?
 *
 * Valider est DÉFINITIF, et le composeur restait pourtant ouvert : on
 * pouvait continuer à écrire, à dicter et à envoyer des actions après avoir
 * dit qu'on avait fini. Le MJ est peut-être déjà en train de résoudre, et
 * une action arrivée après coup n'entrerait dans aucun tour.
 *
 * Le hors-jeu, lui, reste ouvert : c'est précisément le canal fait pour
 * parler ENTRE les tours, il n'avance pas le temps du jeu et ne part jamais
 * au MJ. Le fermer priverait la table du seul endroit où patienter ensemble.
 */
const peutEcrire = computed(() => {
    if (form.canal === 'hors_jeu') return true;

    if (props.tour?.statut !== 'ouvert') return false;

    return !(
        props.tour?.monStatut === 'valide' || props.tour?.monStatut === 'passe'
    );
});

/** Une validation n'a de sens que dans la fiction, et sur un tour ouvert. */
/** Moi, pour me reconnaître dans la liste de la table. */
const moiId = computed(() => usePage().props.auth?.user?.id ?? null);

const peutValider = computed(
    () =>
        !props.partie.enMiseEnPlace &&
        props.aUneFiche &&
        !personnageDisparu.value,
);

/**
 * La partie tourne, mais ce joueur n'a pas de personnage.
 *
 * Ce n'est pas censé arriver, les invitations se ferment au lancement.
 * Mais une génération de fiche qui échoue laisse exactement cet état, et
 * sans un mot le joueur se retrouve devant un fil qu'il peut lire et
 * aucune façon d'y entrer.
 */
const besoinDeFiche = computed(
    () => !props.aUneFiche && !props.partie.enMiseEnPlace,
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

/** Idem, mais pour le seul canal public : les deux ne se valent pas. */
const jAiEnvoyePublic = ref(false);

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
    () => {
        jAiEcritCeTour.value = false;
        jAiEnvoyePublic.value = false;
    },
);

const envoyer = () => {
    if (form.contenu.trim() === '') return;

    form.post(route('parties.messages.store', props.partie.slug), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('contenu');
            // Envoyé veut dire envoyé : le brouillon du canal part avec,
            // sinon revenir dessus ressusciterait le texte déjà posté.
            brouillons[form.canal] = '';
            jAiEcritCeTour.value = true;

            if (form.canal === 'public') jAiEnvoyePublic.value = true;

            // Envoyé veut dire aussi que la phrase est finie : le micro se
            // referme, au lieu d'attendre un clic de plus (demande du
            // 8 décembre 2026).
            arreter();
        },
    });
};

// Un envoi à la fois : valider est définitif, le bouton n'a pas à rester
// cliquable pendant que la requête part.
const envoiEnCours = ref(false);

const action = (nom) =>
    router.post(
        route(`parties.tour.${nom}`, props.partie.slug),
        {},
        {
            preserveScroll: true,
            onStart: () => (envoiEnCours.value = true),
            onFinish: () => (envoiEnCours.value = false),
        },
    );

const confirmation = useConfirmation();

/**
 * Ai-je agi DEVANT la table ?
 *
 * Avoir parlé n'est pas avoir agi en public : une question de règle au MJ
 * compte comme un message, et validait le tour sans que personne ne voie
 * rien venir.
 */
const jAiParlePublic = computed(
    () => props.tour?.jAiParlePublic === true || jAiEnvoyePublic.value,
);

/**
 * Valider sans avoir rien dit en public.
 *
 * Le cas le plus fréquent n'est pas le choix de se taire : c'est le texte
 * resté dans le champ, écrit et jamais envoyé. Et valider est DÉFINITIF,
 * le MJ peut déjà être en train de résoudre. Une question suffit à
 * rattraper ce qu'aucun bouton ne rattrape après coup.
 */
const valider = async () => {
    if (!jAiParlePublic.value) {
        const brouillonEnAttente = form.contenu.trim() !== '';

        const ok = await confirmation.demander({
            titre: "Vous n'avez pas envoyé de message public.",
            texte: brouillonEnAttente
                ? 'Le texte que vous venez d’écrire est encore dans le champ : il n’a pas été envoyé, et le MJ ne le lira pas.'
                : 'Votre personnage ne fera rien de visible pour la table pendant ce tour.',
            detail: 'Valider est définitif : le MJ résout dès que tout le monde a validé.',
            action: 'Terminer mon tour',
        });

        if (!ok) return;
    }

    action('valider');
};

const jAiJoue = computed(
    () =>
        props.tour?.monStatut === 'valide' || props.tour?.monStatut === 'passe',
);

// Valider ferme la parole : laisser le micro ouvert le faisait continuer a
// ecrire dans un champ desormais verrouille, et le joueur se voyait ecoute
// alors que plus rien ne partirait.
//
// Et le canal RETOMBE EN PUBLIC : l'onglet choisi au tour precedent restait
// la au tour suivant, exactement la ou le joueur ne regarde plus, et il
// ecrivait au MJ en croyant parler a la table (constate le 8 decembre
// 2026). Si le public n'est pas ouvert (mise en place, personnage disparu),
// le garde-fou de `watch(canaux)` choisit deja le premier canal valide.
watch(jAiJoue, (fini) => {
    if (!fini) return;

    arreter();

    if (canaux.value.some((c) => c.valeur === 'public')) {
        form.canal = 'public';
    }
});
</script>

<template>
    <!-- Aucun canal ouvert et rien a dire : seul, avant d'avoir une fiche,
         il n'y a personne a qui ecrire et rien a jouer. Mieux vaut pas de
         composeur qu'un composeur inerte. -->
    <div
        v-if="canaux.length || besoinDeFiche || personnageDisparu"
        class="relative border-t border-parchemin-200 bg-parchemin-100/70 px-4 py-3 dark:border-encre-700 dark:bg-encre-900/60 sm:px-6"
    >
        <span
            class="absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-laiton-400/50 to-transparent dark:via-laiton-600/50"
            aria-hidden="true"
        ></span>

        <p
            v-if="personnageDisparu"
            class="mb-2 text-xs text-stone-600 dark:text-stone-400"
        >
            Votre personnage ne peut plus agir : la partie continue avec les
            survivants, et vous suivez le récit.
            <template v-if="canaux.length">
                La messagerie vous reste ouverte.
            </template>
        </p>

        <p
            v-if="besoinDeFiche"
            class="mb-2 text-xs text-stone-600 dark:text-stone-400"
        >
            Vous n'avez pas encore de personnage : vous pouvez lire la partie,
            pas y agir.
            <a
                :href="partie.lienPersonnage"
                class="font-medium text-amber-800 underline underline-offset-2 dark:text-amber-300"
            >
                Créer mon personnage
            </a>
        </p>

        <div
            v-if="canaux.length > 1"
            class="mb-2 flex flex-wrap items-center gap-2"
        >
            <!-- Les canaux en onglets de registre : le canal actif est
                 souligné d'un filet de laiton, comme un signet, plutôt
                 qu'encadré comme un bouton de plus. -->
            <button
                v-for="canal in canaux"
                :key="canal.valeur"
                type="button"
                class="mention border-b-2 px-1.5 pb-1 pt-0.5 transition"
                :class="
                    form.canal === canal.valeur
                        ? 'border-laiton-500 text-laiton-600 dark:border-laiton-400 dark:text-laiton-400'
                        : 'border-transparent text-stone-400 hover:border-parchemin-300 hover:text-stone-700 dark:text-stone-600 dark:hover:border-encre-700 dark:hover:text-stone-300'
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
                    class="rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 dark:border-encre-700"
                />
                Question de règle (hors-fiction)
            </label>
        </div>

        <template v-if="canaux.length">
            <p class="mb-2 text-xs text-stone-500 dark:text-stone-400">
                {{ canalActif.aide }}
            </p>

            <form @submit.prevent="envoyer">
                <div class="relative">
                    <!-- Le fond du champ change avec le canal : laiton sourd
                         pour le privé au MJ, lierre sourd pour la messagerie,
                         page nue pour le public. Le filet d'onglet est trop
                         discret pour porter seul une erreur qui ne se
                         rattrape pas : un message parti au mauvais
                         destinataire. -->
                    <textarea
                        v-model="form.contenu"
                        rows="4"
                        :disabled="!peutEcrire"
                        class="block max-h-80 min-h-[5.5rem] w-full resize-y rounded-md border-parchemin-200 text-[15px] shadow-sm transition-colors focus:border-amber-500 focus:ring-amber-500 disabled:bg-parchemin-100 disabled:text-stone-400 dark:border-encre-700 dark:text-stone-200 dark:placeholder:text-stone-500"
                        :class="canalActif?.fond"
                        :placeholder="
                            peutEcrire
                                ? canalActif.invite
                                : jAiJoue
                                  ? 'Vous avez validé votre tour.'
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
                                : 'border-parchemin-200 bg-parchemin-50 text-stone-500 hover:bg-parchemin-100 dark:border-encre-700 dark:bg-encre-800 dark:text-stone-400 dark:hover:bg-encre-700'
                        "
                        :title="
                            enEcoute
                                ? 'Terminer la dictée'
                                : 'Dicter mon action : le micro se referme à l\'envoi, ou de lui-même après un long silence'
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

                <!-- Le micro survit aux pauses de réflexion, et on le dit,
                 sinon un silence donne l'impression d'un plantage. Mais il a
                 une fin : l'envoi du message, ou quinze secondes sans un mot
                 (amendement du 8 décembre 2026). -->
                <p
                    v-if="enEcoute"
                    class="mt-1 flex flex-wrap items-center gap-x-2 text-xs italic text-stone-500 dark:text-stone-400"
                    aria-live="polite"
                >
                    <!-- Le texte reconnu s'écrit dans le champ, pas ici : on
                     voit sa phrase se former là où on la corrigera. -->
                    <span>
                        Je vous écoute. Prenez le temps de réfléchir : le micro
                        se referme à l'envoi, ou après un long silence.
                    </span>
                    <button
                        type="button"
                        class="rounded border border-parchemin-200 px-2 py-0.5 text-xs not-italic text-stone-600 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-400 dark:hover:bg-encre-700"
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

                <!-- L'état de la table, au-dessus des boutons : c'est là
                     que le regard est au moment de décider si l'on valide
                     ou si l'on attend encore. -->
                <TableDuTour
                    v-if="peutValider"
                    class="mt-2"
                    :table="tour?.table ?? []"
                    :moi="moiId"
                />

                <div class="mt-2 flex flex-wrap items-center gap-2">
                    <!-- Le libellé dit le DESTINATAIRE : « Envoyer » tout
                         court laissait partir au MJ un texte qu'on croyait
                         adresser à la table. -->
                    <button
                        type="submit"
                        :disabled="form.processing || !peutEcrire"
                        class="rounded-md bg-stone-800 px-4 py-2 text-sm text-white transition hover:bg-stone-700 disabled:cursor-not-allowed disabled:opacity-40 dark:bg-parchemin-100 dark:text-encre-900 dark:hover:bg-parchemin-50"
                    >
                        {{ canalActif?.bouton ?? 'Envoyer' }}
                    </button>

                    <!-- Valider n'a de sens qu'après avoir parlé : le bouton
                     reste inerte tant que rien n'a été écrit ce tour-ci. -->
                    <!-- Qui a parlé en public sans valider fait patienter
                         toute la table : le bouton le rappelle d'une lueur
                         et d'une respiration douce, jamais d'un cri. -->
                    <button
                        v-if="peutValider && !jAiJoue"
                        type="button"
                        :disabled="!jAiParle || !peutEcrire || envoiEnCours"
                        class="rounded-md bg-amber-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-amber-500 disabled:cursor-not-allowed disabled:opacity-40 dark:bg-amber-700 dark:hover:bg-amber-600"
                        :class="{ 'rappel-validation': jAiParlePublic }"
                        :title="
                            jAiParle
                                ? 'Le MJ résoudra le tour quand tout le monde aura validé'
                                : 'Écrivez d\'abord ce que fait votre personnage'
                        "
                        @click="valider"
                    >
                        Valider mon tour
                    </button>

                    <!-- Valider est DÉFINITIF : le MJ peut déjà être en train de
                     résoudre, et reprendre sa parole après coup reviendrait à
                     retirer une action qu'il a lue. -->
                    <!-- L'attente, avec le signe d'attente du projet : un
                         message vert seul se lisait comme une confirmation
                         et non comme « il se passe quelque chose ». -->
                    <p
                        v-else-if="peutValider"
                        class="texte-fiche flex items-center gap-2 text-stone-600 dark:text-stone-400"
                        aria-live="polite"
                    >
                        <DeQuiRoule class="h-5 w-5" />
                        <span>
                            {{
                                tour?.attendus?.length
                                    ? 'Tour validé. On attend encore ' +
                                      tour.attendus
                                          .map((j) => j.name)
                                          .join(', ') +
                                      '.'
                                    : 'Tour validé. Le maître du jeu écrit…'
                            }}
                        </span>
                    </p>
                </div>
            </form>
        </template>

        <ModaleDeConfirmation
            :ouverte="confirmation.ouverte.value"
            v-bind="confirmation.options.value"
            @repondre="confirmation.repondre"
        />
    </div>
</template>

<style scoped>
/* Le rappel de validation : une lueur ambrée qui respire, assez pour
   accrocher l'œil en vision périphérique, jamais assez pour déranger la
   lecture. Celui qui a parlé en public sans valider fait patienter toute
   la table, et c'est le moment où il faut le lui dire. */
.rappel-validation {
    animation: respiration-validation 2.6s ease-in-out infinite;
}

@keyframes respiration-validation {
    0%,
    100% {
        transform: scale(1);
        box-shadow: 0 0 0 0 rgba(217, 119, 6, 0);
    }
    50% {
        transform: scale(1.04);
        box-shadow: 0 0 14px 2px rgba(217, 119, 6, 0.45);
    }
}

/* Le mouvement réduit garde la lueur, qui suffit à rappeler, et retire la
   pulsation : c'est précisément ce que cette préférence demande. */
@media (prefers-reduced-motion: reduce) {
    .rappel-validation {
        animation: none;
        box-shadow: 0 0 10px 1px rgba(217, 119, 6, 0.35);
    }
}
</style>

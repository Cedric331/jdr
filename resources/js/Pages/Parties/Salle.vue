<script setup>
import { computed, onMounted, onUnmounted, provide, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import BasculeTheme from '@/Components/BasculeTheme.vue';
import CharacterSheet from '@/Components/Jeu/CharacterSheet.vue';
import PremierePartie from '@/Components/Jeu/PremierePartie.vue';
import ReglagesVoix from '@/Components/Jeu/ReglagesVoix.vue';
import JournalPanel from '@/Components/Jeu/JournalPanel.vue';
import BlocNotes from '@/Components/Jeu/BlocNotes.vue';
import BandeauRecap from '@/Components/Jeu/BandeauRecap.vue';
import EtatDeLaTable from '@/Components/Jeu/EtatDeLaTable.vue';
import FinDePartie from '@/Components/Jeu/FinDePartie.vue';
import IndicateurAttente from '@/Components/Jeu/IndicateurAttente.vue';
import PoigneeDeColonne from '@/Components/Jeu/PoigneeDeColonne.vue';
import ReglagesAffichage from '@/Components/Jeu/ReglagesAffichage.vue';
import StoryFeed from '@/Components/Jeu/StoryFeed.vue';
import TurnBanner from '@/Components/Jeu/TurnBanner.vue';
import TurnComposer from '@/Components/Jeu/TurnComposer.vue';
import { usePartieStore } from '@/Stores/partie';
import { useAlertesDeTour } from '@/Composables/useAlertesDeTour';
import { useLectureVocale } from '@/Composables/useLectureVocale';
import {
    PANNEAU_DEFAUT,
    PANNEAU_MAX,
    PANNEAU_MIN,
    useConfortDeLecture,
} from '@/Composables/useConfortDeLecture';

const props = defineProps({
    partie: Object,
    tour: Object,
    joueurs: Array,
    messages: Array,
    maFiche: Object,
    journal: { type: Array, default: () => [] },
    notes: { type: String, default: '' },
    glossaire: { type: Object, default: () => ({}) },
    prochainPalierXp: { type: Number, default: null },
    jets: { type: Array, default: () => [] },
    images: { type: Array, default: () => [] },

    // Le « précédemment... », payé une fois et relu autant qu'on veut.
    recap: { type: Object, default: null },

    // Ce que le serveur tient à la place du MJ. `combat` est nul la
    // plupart du temps : on ne se bat que quelques tours par séance.
    combat: { type: Object, default: null },
    temps: { type: Object, default: null },

    // Ce que SON personnage laisserait au monde, à confirmer.
    chronique: { type: Object, default: null },
});

const page = usePage();
const store = usePartieStore();

const etatInitial = () => ({
    partieId: props.partie.id,
    messages: props.messages,
    tour: props.tour,
    joueurs: props.joueurs,
    jets: props.jets,
    images: props.images,
    combat: props.combat,
    temps: props.temps,
    terminee: props.partie.terminee,
});

store.initialiser(etatInitial());

// Inertia remplace les props à chaque navigation : le store doit suivre,
// sinon l'écran affiche l'état du tour précédent.
watch(
    () => props.messages,
    () => store.initialiser(etatInitial()),
);
watch(
    () => props.tour,
    (tour) => store.majTour(tour),
);

onMounted(() => store.ecouter(page.props.auth.user.id));
onUnmounted(() => store.arreter());

/**
 * La mise en place se termine toute seule.
 *
 * `enMiseEnPlace`, `peutLancer` et `sansFiche` sont calculés côté serveur :
 * sans ce rafraîchissement, l'hôte ne verrait jamais apparaître le bouton
 * « Lancer la partie » quand le dernier joueur finit sa fiche, et le bandeau
 * de mise en place resterait affiché après l'ouverture de la scène. Il
 * faudrait recharger à la main, exactement ce qu'on veut éviter.
 *
 * On ne recharge que pendant la mise en place : une fois la partie lancée,
 * le temps réel suffit et aucune requête de plus n'est faite.
 */
const rafraichirLaMiseEnPlace = () => {
    if (!props.partie.enMiseEnPlace) return;

    router.reload({ only: ['partie', 'tour', 'joueurs', 'maFiche'] });
};

watch(() => store.fiches, rafraichirLaMiseEnPlace, { deep: true });
watch(() => store.tour?.id, rafraichirLaMiseEnPlace);

/**
 * La voix, partagée par toute la salle.
 *
 * Un seul moteur de synthèse pour tout le fil : sinon deux messages
 * pourraient parler en même temps. Chaque bouton « Écouter » et le panneau
 * de réglages y accèdent par `inject`.
 */
const voix = useLectureVocale({
    // En mode serveur, la cle d'une entree du fil (`m12`) designe le
    // message dont on veut le son. Le serveur applique la MEME regle de
    // visibilite que pour le texte : l'audio d'un message privé n'est pas
    // téléchargeable par les autres.
    audioServeur: props.partie.voixServeur
        ? (cle, timbre) => {
              const commun = {
                  partie: props.partie.slug,
                  // Omis plutôt que vide : une préférence absente laisse le
                  // serveur servir sa voix par défaut.
                  voix: timbre || undefined,
              };

              // L'extrait des réglages ne porte sur aucun message : il a sa
              // propre route, sinon il faudrait qu'une narration existe
              // déjà pour pouvoir choisir sa voix.
              if (cle === '__essai__') {
                  return route('parties.voix.essai', commun);
              }

              return typeof cle === 'string' && cle.startsWith('m')
                  ? route('parties.voix', {
                        ...commun,
                        message: cle.slice(1),
                    })
                  : null;
          }
        : null,
    voixServeur: props.partie.voixCatalogue ?? [],
    moteurServeur: props.partie.voixMoteur ?? '',
});
provide('voix', voix);

/**
 * Le confort de lecture, posé une fois sur la salle.
 *
 * Les composants ne savent pas qu'il existe : ils portent des classes qui
 * lisent les variables CSS. C'est ce qui permet de régler la taille du
 * texte sans qu'aucun d'eux ait à recevoir le réglage en propriété.
 */
const confort = useConfortDeLecture();
provide('confort', confort);

/**
 * Prévenir quand la table attend.
 *
 * Une séance de deux heures, chacun chez soi, se passe à moitié dans un
 * autre onglet. Rien ne sort du navigateur, et rien ne se déclenche quand
 * l'onglet est sous les yeux du joueur.
 */
const alertes = useAlertesDeTour({
    titre: props.partie.titre,
    estMonTour: computed(
        () =>
            store.tour?.statut === 'ouvert' &&
            store.tour?.monStatut === 'en_attente' &&
            !store.terminee,
    ),
    mjAEcrit: computed(() => {
        const dernier = store.messagesDuFil[store.messagesDuFil.length - 1];

        return dernier?.auteurType === 'mj' ? dernier.id : null;
    }),
});
provide('alertes', alertes);

/**
 * L'épilogue vient d'être écrit : la salle redemande la page.
 *
 * Tout ce qui change est décidé par le serveur, le composeur coupé, la
 * Chronique à confirmer, le bandeau de fin. Le deviner côté navigateur
 * reviendrait à écrire deux fois la même règle.
 */
watch(
    () => store.terminee,
    (finie) => {
        if (finie && !props.partie.terminee) router.reload();
    },
);

/**
 * Lancer la partie : un appel, celui de la scène d'ouverture.
 *
 * Le bouton se verrouille le temps que le MJ écrive, un double clic
 * paierait deux ouvertures.
 */
const lancementEnCours = ref(false);

const lancer = () =>
    router.post(
        route('parties.lancer', props.partie.slug),
        {},
        {
            preserveScroll: true,
            onStart: () => (lancementEnCours.value = true),
            onFinish: () => (lancementEnCours.value = false),
        },
    );

/**
 * L'ouverture se joue dans un job, pas dans la requête.
 *
 * Le bouton redevenait disponible dès que le POST rendait la main, c'est à
 * dire bien avant que le MJ ait écrit un mot : l'hôte cliquait et ne voyait
 * plus rien bouger. On redemande donc l'état tant que le travail court. Un
 * simple rafraîchissement suffit, comme à la création des fiches : cela ne
 * dure que quelques secondes et ne vaut pas un canal temps réel de plus.
 */
let veilleOuverture = null;

const surveillerLOuverture = () => {
    clearInterval(veilleOuverture);

    if (!props.partie.ouvertureEnCours) return;

    veilleOuverture = setInterval(() => {
        router.reload({ only: ['partie', 'tour', 'messages'] });
    }, 3000);
};

watch(() => props.partie.ouvertureEnCours, surveillerLOuverture, {
    immediate: true,
});

onUnmounted(() => clearInterval(veilleOuverture));

watch(
    () => store.messagesDuFil.length,
    () => {
        if (!voix.auto.value) return;

        const dernier = store.messagesDuFil[store.messagesDuFil.length - 1];

        if (dernier?.auteurType === 'mj') {
            voix.lire(dernier.contenu, `m${dernier.id}`);
        }
    },
);

const ongletActif = ref('fiche');
const tiroirOuvert = ref(false);

const ONGLETS = [
    { cle: 'fiche', libelle: 'Fiche' },
    { cle: 'journal', libelle: 'Journal' },
    { cle: 'notes', libelle: 'Notes' },
    { cle: 'horsjeu', libelle: 'Hors-jeu' },
    { cle: 'table', libelle: 'Table' },
];

const lienInvitation = ref(null);
const copie = ref(false);

const inviter = () =>
    router.post(
        route('parties.invitations.store', props.partie.slug),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                lienInvitation.value =
                    page.props.flash?.invitation?.lien ?? null;
            },
        },
    );

/**
 * Les deux actions qui DÉPENSENT. Elles annoncent ce qu'elles vont faire :
 * chacune déclenche un appel facturé.
 */
const terminer = () => {
    if (
        !window.confirm(
            'Mettre un terme à la partie ?\n\n' +
                'Le maître du jeu écrira un épilogue, ce qui coûte un appel. ' +
                'Ensuite, plus aucun tour ne pourra être joué.',
        )
    ) {
        return;
    }

    router.post(
        route('parties.terminer', props.partie.slug),
        {},
        { preserveScroll: true },
    );
};

const demanderRecap = () => {
    if (
        !window.confirm(
            'Demander un rappel de ce qui vient de se passer ?\n\n' +
                'Cela coûte un appel, bon marché : seuls les derniers tours ' +
                'sont envoyés, pas toute la partie.',
        )
    ) {
        return;
    }

    router.post(
        route('parties.recap', props.partie.slug),
        {},
        { preserveScroll: true },
    );
};

const illustrer = () =>
    router.post(
        route('parties.illustrer', props.partie.slug),
        {},
        { preserveScroll: true },
    );

const copier = async () => {
    await navigator.clipboard.writeText(lienInvitation.value);
    copie.value = true;
    setTimeout(() => (copie.value = false), 2000);
};
</script>

<template>
    <Head :title="partie.titre" />

    <div
        class="flex h-screen flex-col bg-stone-100 dark:bg-encre-700"
        :style="confort.variables.value"
    >
        <!-- Bandeau de partie -->
        <header
            class="flex items-center gap-3 border-b border-stone-200 bg-white px-4 py-2.5 dark:border-encre-700 dark:bg-encre-800 sm:px-6"
        >
            <Link
                :href="route('parties.index')"
                class="text-stone-400 transition hover:text-stone-700 dark:text-stone-500 dark:hover:text-stone-300"
                title="Mes parties"
            >
                ←
            </Link>

            <h1
                class="truncate font-serif text-base text-stone-900 dark:text-stone-100"
            >
                {{ partie.titre }}
            </h1>

            <span
                class="hidden text-xs text-stone-500 dark:text-stone-400 sm:inline"
            >
                {{ partie.regles }}
            </span>

            <div class="ml-auto flex items-center gap-2">
                <BasculeTheme compact />

                <ReglagesAffichage />

                <ReglagesVoix />

                <button
                    v-if="partie.imagesActivees"
                    type="button"
                    class="rounded border border-stone-300 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-stone-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                    title="Demander une illustration de la scène"
                    @click="illustrer"
                >
                    Illustrer
                </button>

                <button
                    v-if="partie.peutDemanderRecap"
                    type="button"
                    class="rounded border border-stone-300 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-stone-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                    title="Un rappel de ce qui vient de se passer. Coûte un appel."
                    @click="demanderRecap"
                >
                    Rappel
                </button>

                <!-- La table se ferme au lever de rideau : le bouton disparaît
                     au lieu de rester là et d'échouer en silence. -->
                <button
                    v-if="partie.peutInviter"
                    type="button"
                    class="rounded border border-stone-300 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-stone-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                    title="Possible tant que la partie n'est pas lancée."
                    @click="inviter"
                >
                    Inviter
                </button>

                <button
                    v-if="partie.peutTerminer && !partie.enMiseEnPlace"
                    type="button"
                    class="rounded border border-stone-300 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-stone-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                    title="Le MJ écrira un épilogue. Coûte un appel."
                    @click="terminer"
                >
                    Terminer
                </button>

                <button
                    type="button"
                    class="rounded border border-stone-300 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-stone-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700 lg:hidden"
                    @click="tiroirOuvert = !tiroirOuvert"
                >
                    Panneau
                </button>
            </div>
        </header>

        <div
            v-if="lienInvitation"
            class="flex flex-wrap items-center gap-2 border-b border-amber-200 bg-amber-50 px-4 py-2 text-sm dark:border-amber-900/60 dark:bg-amber-950/40 sm:px-6"
        >
            <span class="text-amber-900 dark:text-amber-200"
                >Lien d'invitation :</span
            >
            <code
                class="flex-1 truncate rounded bg-white px-2 py-1 text-xs text-stone-700 dark:bg-encre-800 dark:text-stone-300"
            >
                {{ lienInvitation }}
            </code>
            <button
                type="button"
                class="rounded bg-amber-600 px-2.5 py-1 text-xs text-white transition hover:bg-amber-500"
                @click="copier"
            >
                {{ copie ? 'Copié' : 'Copier' }}
            </button>
        </div>

        <!-- Mise en place : la partie n'est pas encore ouverte. -->
        <div
            v-if="partie.enMiseEnPlace"
            class="border-b border-stone-200 bg-stone-50 px-4 py-3 dark:border-encre-700 dark:bg-encre-800 sm:px-6"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p
                        class="text-sm font-medium text-stone-800 dark:text-stone-200"
                    >
                        La partie n'a pas encore commencé.
                    </p>
                    <p
                        class="mt-0.5 text-xs text-stone-600 dark:text-stone-400"
                    >
                        <template v-if="partie.sansFiche.length">
                            En attente d'un personnage :
                            {{ partie.sansFiche.join(', ') }}.
                        </template>
                        <template v-else>
                            Tout le monde a son personnage. L'hôte peut ouvrir
                            la scène.
                        </template>
                        Seul le canal hors-jeu est ouvert pour l'instant.
                        <span class="block">
                            Lancer la partie écrit la scène d'ouverture et
                            <strong class="font-medium">ferme la table</strong>
                            : plus aucune invitation ensuite.
                        </span>
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <a
                        v-if="!maFiche && !partie.ouvertureEnCours"
                        :href="partie.lienPersonnage"
                        class="rounded-md bg-stone-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-stone-700 dark:bg-stone-100 dark:text-encre-900 dark:hover:bg-white"
                    >
                        Créer mon personnage
                    </a>
                    <button
                        v-if="partie.peutLancer && !partie.ouvertureEnCours"
                        type="button"
                        class="rounded-md bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-600 disabled:opacity-50"
                        :disabled="lancementEnCours"
                        @click="lancer"
                    >
                        {{ lancementEnCours ? 'Envoi…' : 'Lancer la partie' }}
                    </button>
                </div>
            </div>

            <!-- Ce que le MJ est en train de faire, ou ce qui l'en a
                 empêché. Posé sous le bouton : c'est là que l'hôte
                 regarde après avoir cliqué. -->
            <IndicateurAttente
                v-if="partie.ouvertureEnCours || partie.ouvertureErreur"
                class="mt-3"
                titre="Le maître du jeu prépare la scène d'ouverture"
                detail="Il pose le lieu, les personnages présents et l'accroche, puis ouvre le premier tour. Comptez une poignée de secondes."
                :erreur="partie.ouvertureErreur"
            >
                <template #actions>
                    <button
                        v-if="partie.peutLancer"
                        type="button"
                        class="rounded border border-rose-300 px-2.5 py-1 text-xs font-medium text-rose-900 transition hover:bg-rose-100 dark:border-rose-800 dark:text-rose-200 dark:hover:bg-rose-900/40"
                        @click="lancer"
                    >
                        Relancer l'ouverture
                    </button>
                </template>
            </IndicateurAttente>
        </div>

        <div class="flex flex-1 overflow-hidden">
            <!-- Fil de l'aventure -->
            <main class="flex flex-1 flex-col bg-white dark:bg-encre-800">
                <PremierePartie />

                <!-- Le « précédemment... », payé une fois et relu autant
                     qu'on veut. Replié d'un clic. -->
                <BandeauRecap v-if="recap" :recap="recap" />

                <TurnBanner
                    v-if="!partie.terminee"
                    :tour="store.tour"
                    :partie="partie"
                />

                <!-- Le combat et la date, tenus par le serveur. Le bandeau
                     disparaît entièrement quand il n'y a rien à dire. -->
                <EtatDeLaTable :combat="store.combat" :temps="store.temps" />

                <StoryFeed
                    :partie="partie.slug"
                    :entrees="store.fil"
                    :narration-en-cours="store.narrationEnCours"
                    :mj-ecrit="store.mjEcrit"
                />

                <!-- L'histoire est finie : plus de composeur, et chacun
                     décide de ce que son personnage laisse au monde. -->
                <FinDePartie
                    v-if="partie.terminee"
                    :partie="partie"
                    :chronique="chronique"
                />
                <TurnComposer v-else :partie="partie" :tour="store.tour" />
            </main>

            <!-- La barre qui règle la largeur du panneau. Invisible sur
                 mobile, où le panneau est un tiroir plein écran. -->
            <PoigneeDeColonne
                v-model="confort.largeurPanneau.value"
                :min="PANNEAU_MIN"
                :max="PANNEAU_MAX"
                :defaut="PANNEAU_DEFAUT"
            />

            <!-- Panneau latéral : tiroir sur mobile, colonne sur grand écran.

                 Colonne en `flex` : la barre d'onglets reste en place et
                 seul le contenu défile, sinon on perd les onglets dès qu'on
                 descend dans une fiche un peu fournie. -->
            <aside
                class="police-panneau fixed inset-y-0 right-0 z-20 flex w-80 transform flex-col border-l border-stone-200 bg-stone-50 transition-transform dark:border-encre-700 dark:bg-encre-800 lg:static lg:z-auto lg:w-[var(--jdr-largeur-panneau)] lg:translate-x-0"
                :class="tiroirOuvert ? 'translate-x-0' : 'translate-x-full'"
            >
                <div
                    class="defilement-discret flex shrink-0 items-center gap-1 overflow-x-auto border-b border-stone-200 bg-white px-2 dark:border-encre-700 dark:bg-encre-800"
                >
                    <button
                        v-for="onglet in ONGLETS"
                        :key="onglet.cle"
                        type="button"
                        class="shrink-0 border-b-2 px-2.5 py-2.5 text-xs transition"
                        :class="
                            ongletActif === onglet.cle
                                ? 'border-amber-600 text-stone-900 dark:text-stone-100'
                                : 'border-transparent text-stone-500 hover:text-stone-800 dark:text-stone-400 dark:hover:text-stone-200'
                        "
                        @click="ongletActif = onglet.cle"
                    >
                        {{ onglet.libelle }}
                    </button>

                    <button
                        type="button"
                        class="sticky right-0 ml-auto bg-white px-2 text-stone-400 dark:bg-encre-800 dark:text-stone-500 lg:hidden"
                        @click="tiroirOuvert = false"
                    >
                        ✕
                    </button>
                </div>

                <div class="defilement-discret min-h-0 flex-1 overflow-y-auto">
                    <CharacterSheet
                        v-if="ongletActif === 'fiche'"
                        :fiche="maFiche"
                        :lien-creation="partie.lienPersonnage"
                        :glossaire="glossaire"
                        :prochain-palier-xp="prochainPalierXp"
                    />

                    <JournalPanel
                        v-else-if="ongletActif === 'journal'"
                        :entrees="journal"
                    />

                    <!-- Le carnet personnel : ni les autres joueurs, ni le MJ,
                     ni l'IA ne le lisent. -->
                    <BlocNotes
                        v-else-if="ongletActif === 'notes'"
                        :partie="partie.slug"
                        :contenu="notes"
                    />

                    <!-- Le hors-jeu a son propre fil : il n'est jamais envoyé au MJ
                     et n'avance pas le temps du jeu. -->
                    <div v-else-if="ongletActif === 'horsjeu'" class="p-4">
                        <!-- Ce canal n'allait pas de soi, et l'ignorer coûte
                             cher : c'est ici que tombent les avertissements
                             du serveur quand quelque chose échoue. -->
                        <p
                            class="mb-4 rounded border border-stone-200 bg-white p-3 text-xs leading-relaxed text-stone-600 dark:border-encre-700 dark:bg-encre-900/40 dark:text-stone-400"
                        >
                            La discussion entre joueurs, à côté de la fiction :
                            s'organiser, commenter, poser une question à la
                            table. Le maître du jeu ne la lit
                            <strong class="font-medium">jamais</strong>, elle
                            n'entre dans aucun prompt et ne coûte rien. Le temps
                            du jeu n'avance pas.
                            <span class="mt-1 block">
                                Pour y écrire, choisissez « Hors-jeu » dans le
                                sélecteur au-dessus de la zone de saisie. C'est
                                aussi ici que le serveur signale ses pannes.
                            </span>
                        </p>

                        <p
                            v-if="store.horsJeu.length === 0"
                            class="text-sm text-stone-500 dark:text-stone-400"
                        >
                            Rien ici pour l'instant.
                        </p>
                        <ul v-else class="space-y-3">
                            <li v-for="m in store.horsJeu" :key="m.id">
                                <p
                                    class="text-xs font-medium text-stone-700 dark:text-stone-300"
                                >
                                    {{ m.auteur }}
                                </p>
                                <p
                                    class="whitespace-pre-wrap text-sm text-stone-600 dark:text-stone-400"
                                >
                                    {{ m.contenu }}
                                </p>
                            </li>
                        </ul>
                    </div>

                    <ul v-else class="space-y-1 p-4">
                        <li
                            v-for="joueur in joueurs"
                            :key="joueur.id"
                            class="flex items-center gap-2 text-sm"
                        >
                            <span
                                class="h-2 w-2 rounded-full"
                                :class="
                                    store.estEnLigne(joueur.id)
                                        ? 'bg-emerald-500'
                                        : 'bg-stone-300'
                                "
                                :title="
                                    store.estEnLigne(joueur.id)
                                        ? 'En ligne'
                                        : 'Hors ligne'
                                "
                            ></span>
                            <span class="text-stone-800 dark:text-stone-200">{{
                                joueur.nom
                            }}</span>
                            <span
                                v-if="joueur.role === 'hote'"
                                class="text-xs text-stone-400 dark:text-stone-500"
                            >
                                hôte
                            </span>
                        </li>
                    </ul>
                </div>
            </aside>
        </div>
    </div>
</template>

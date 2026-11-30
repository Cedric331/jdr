<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import CharacterSheet from '@/Components/Jeu/CharacterSheet.vue';
import JournalPanel from '@/Components/Jeu/JournalPanel.vue';
import StoryFeed from '@/Components/Jeu/StoryFeed.vue';
import TurnBanner from '@/Components/Jeu/TurnBanner.vue';
import TurnComposer from '@/Components/Jeu/TurnComposer.vue';
import { usePartieStore } from '@/Stores/partie';
import { useLectureVocale } from '@/Composables/useDictee';

const props = defineProps({
    partie: Object,
    tour: Object,
    joueurs: Array,
    messages: Array,
    maFiche: Object,
    journal: { type: Array, default: () => [] },
    jets: { type: Array, default: () => [] },
    images: { type: Array, default: () => [] },
});

const page = usePage();
const store = usePartieStore();

store.initialiser({
    partieId: props.partie.id,
    messages: props.messages,
    tour: props.tour,
    joueurs: props.joueurs,
    jets: props.jets,
    images: props.images,
});

// Inertia remplace les props à chaque navigation : le store doit suivre,
// sinon l'écran affiche l'état du tour précédent.
watch(
    () => props.messages,
    (messages) =>
        store.initialiser({
            partieId: props.partie.id,
            messages,
            tour: props.tour,
            joueurs: props.joueurs,
            jets: props.jets,
            images: props.images,
        }),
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
 * faudrait recharger à la main — exactement ce qu'on veut éviter.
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

// Lecture à voix haute de la narration : synthèse native du navigateur,
// donc gratuite. Éteinte par défaut — on ne déclenche pas du son chez
// quelqu'un sans qu'il l'ait demandé.
const voix = useLectureVocale();

/**
 * Lancer la partie : un appel, celui de la scène d'ouverture.
 *
 * Le bouton se verrouille le temps que le MJ écrive — un double clic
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

watch(
    () => store.messagesDuFil.length,
    () => {
        const dernier = store.messagesDuFil[store.messagesDuFil.length - 1];

        if (dernier?.auteurType === 'mj') {
            voix.lire(dernier.contenu);
        }
    },
);

const ongletActif = ref('fiche');
const tiroirOuvert = ref(false);

const ONGLETS = [
    { cle: 'fiche', libelle: 'Ma fiche' },
    { cle: 'journal', libelle: 'Journal' },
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

    <div class="flex h-screen flex-col bg-stone-100">
        <!-- Bandeau de partie -->
        <header
            class="flex items-center gap-3 border-b border-stone-200 bg-white px-4 py-2.5 sm:px-6"
        >
            <Link
                :href="route('parties.index')"
                class="text-stone-400 transition hover:text-stone-700"
                title="Mes parties"
            >
                ←
            </Link>

            <h1 class="truncate font-serif text-base text-stone-900">
                {{ partie.titre }}
            </h1>

            <span class="hidden text-xs text-stone-500 sm:inline">
                {{ partie.regles }}
            </span>

            <div class="ml-auto flex items-center gap-2">
                <button
                    v-if="voix.supportee.value"
                    type="button"
                    class="rounded border px-2.5 py-1 text-xs transition"
                    :class="
                        voix.active.value
                            ? 'border-amber-300 bg-amber-50 text-amber-800'
                            : 'border-stone-300 text-stone-700 hover:bg-stone-100'
                    "
                    :aria-pressed="voix.active.value"
                    :title="
                        voix.active.value
                            ? 'Couper la lecture à voix haute'
                            : 'Lire la narration à voix haute'
                    "
                    @click="voix.basculer"
                >
                    {{ voix.active.value ? '🔊' : '🔈' }} Voix
                </button>

                <button
                    v-if="partie.imagesActivees"
                    type="button"
                    class="rounded border border-stone-300 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-stone-100"
                    title="Demander une illustration de la scène"
                    @click="illustrer"
                >
                    Illustrer
                </button>

                <button
                    v-if="partie.estHote"
                    type="button"
                    class="rounded border border-stone-300 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-stone-100"
                    @click="inviter"
                >
                    Inviter
                </button>

                <button
                    type="button"
                    class="rounded border border-stone-300 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-stone-100 lg:hidden"
                    @click="tiroirOuvert = !tiroirOuvert"
                >
                    Panneau
                </button>
            </div>
        </header>

        <div
            v-if="lienInvitation"
            class="flex flex-wrap items-center gap-2 border-b border-amber-200 bg-amber-50 px-4 py-2 text-sm sm:px-6"
        >
            <span class="text-amber-900">Lien d'invitation :</span>
            <code
                class="flex-1 truncate rounded bg-white px-2 py-1 text-xs text-stone-700"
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
            class="border-b border-stone-200 bg-stone-50 px-4 py-3 sm:px-6"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-stone-800">
                        La partie n'a pas encore commencé.
                    </p>
                    <p class="mt-0.5 text-xs text-stone-600">
                        <template v-if="partie.sansFiche.length">
                            En attente d'un personnage :
                            {{ partie.sansFiche.join(', ') }}.
                        </template>
                        <template v-else>
                            Tout le monde a son personnage. L'hôte peut ouvrir
                            la scène.
                        </template>
                        Seul le canal hors-jeu est ouvert pour l'instant.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <a
                        v-if="!maFiche"
                        :href="partie.lienPersonnage"
                        class="rounded-md bg-stone-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-stone-700"
                    >
                        Créer mon personnage
                    </a>
                    <button
                        v-if="partie.peutLancer"
                        type="button"
                        class="rounded-md bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-600 disabled:opacity-50"
                        :disabled="lancementEnCours"
                        @click="lancer"
                    >
                        {{
                            lancementEnCours
                                ? 'Le MJ écrit…'
                                : 'Lancer la partie'
                        }}
                    </button>
                </div>
            </div>
        </div>

        <div class="flex flex-1 overflow-hidden">
            <!-- Fil de l'aventure -->
            <main class="flex flex-1 flex-col bg-white">
                <TurnBanner :tour="store.tour" :partie="partie" />

                <StoryFeed
                    :entrees="store.fil"
                    :narration-en-cours="store.narrationEnCours"
                    :mj-ecrit="store.mjEcrit"
                />

                <TurnComposer :partie="partie" :tour="store.tour" />
            </main>

            <!-- Panneau latéral : tiroir sur mobile, colonne sur grand écran -->
            <aside
                class="fixed inset-y-0 right-0 z-20 w-80 transform overflow-y-auto border-l border-stone-200 bg-stone-50 transition-transform lg:static lg:z-auto lg:translate-x-0"
                :class="tiroirOuvert ? 'translate-x-0' : 'translate-x-full'"
            >
                <div
                    class="flex items-center gap-1 border-b border-stone-200 bg-white px-2"
                >
                    <button
                        v-for="onglet in ONGLETS"
                        :key="onglet.cle"
                        type="button"
                        class="border-b-2 px-2.5 py-2.5 text-xs transition"
                        :class="
                            ongletActif === onglet.cle
                                ? 'border-amber-600 text-stone-900'
                                : 'border-transparent text-stone-500 hover:text-stone-800'
                        "
                        @click="ongletActif = onglet.cle"
                    >
                        {{ onglet.libelle }}
                    </button>

                    <button
                        type="button"
                        class="ml-auto px-2 text-stone-400 lg:hidden"
                        @click="tiroirOuvert = false"
                    >
                        ✕
                    </button>
                </div>

                <CharacterSheet
                    v-if="ongletActif === 'fiche'"
                    :fiche="maFiche"
                    :lien-creation="partie.lienPersonnage"
                />

                <JournalPanel
                    v-else-if="ongletActif === 'journal'"
                    :entrees="journal"
                />

                <!-- Le hors-jeu a son propre fil : il n'est jamais envoyé au MJ
                     et n'avance pas le temps du jeu. -->
                <div v-else-if="ongletActif === 'horsjeu'" class="p-4">
                    <p
                        v-if="store.horsJeu.length === 0"
                        class="text-sm text-stone-500"
                    >
                        Rien ici. Ce canal reste entre joueurs : le maître du
                        jeu ne le lit jamais.
                    </p>
                    <ul v-else class="space-y-3">
                        <li v-for="m in store.horsJeu" :key="m.id">
                            <p class="text-xs font-medium text-stone-700">
                                {{ m.auteur }}
                            </p>
                            <p
                                class="whitespace-pre-wrap text-sm text-stone-600"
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
                        <span class="text-stone-800">{{ joueur.nom }}</span>
                        <span
                            v-if="joueur.role === 'hote'"
                            class="text-xs text-stone-400"
                        >
                            hôte
                        </span>
                    </li>
                </ul>
            </aside>
        </div>
    </div>
</template>

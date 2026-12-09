<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import ModaleDeConfirmation from '@/Components/ModaleDeConfirmation.vue';
import { useConfirmation } from '@/Composables/useConfirmation';

/**
 * Les réglages de la partie, aux mains de l'hôte, en pleine séance.
 *
 * Deux interrupteurs, et les deux dépensent : les illustrations et la voix
 * jouée. Ce sont des envies de table, pas des choix d'installation : elles
 * s'allument à la création comme au milieu d'une séance, et le MJ en tient
 * compte dès le tour suivant.
 *
 * Un interrupteur coupé par l'administration s'affiche grisé avec sa
 * raison : un réglage qui semble marcher mais ne fait rien userait la
 * confiance plus vite qu'un réglage absent.
 */
const props = defineProps({
    partie: { type: Object, required: true },
});

const ouvert = ref(false);

const surEchap = (e) => {
    if (e.key === 'Escape' && ouvert.value) ouvert.value = false;
};

onMounted(() => window.addEventListener('keydown', surEchap));
onUnmounted(() => window.removeEventListener('keydown', surEchap));

const reglages = computed(() => props.partie.reglages ?? null);

/**
 * Confier la table : l'hospitalité passe à un autre joueur, l'ancien hôte
 * reste à la table en joueur ordinaire. Être hôte ne doit jamais être une
 * prison. La question est posée en entier avant d'agir : après, ce panneau
 * ne s'ouvrira plus pour celui qui vient de confier.
 */
const page = usePage();

const heritiersPossibles = computed(() =>
    (page.props.joueurs ?? []).filter(
        (j) => j.id !== page.props.auth?.user?.id,
    ),
);

const heritierId = ref('');

const confirmation = useConfirmation();

const confier = async () => {
    const heritier = heritiersPossibles.value.find(
        (j) => j.id === Number(heritierId.value),
    );

    if (!heritier) return;

    const accorde = await confirmation.demander({
        titre: `Confier la table à ${heritier.nom} ?`,
        texte:
            `${heritier.nom} devient l'hôte : réglages, invitations et fin ` +
            'de partie passent entre ses mains. Vous restez à la table, en joueur.',
        detail: 'Il pourra vous la confier de nouveau, de la même façon.',
        action: 'Confier la table',
    });

    if (!accorde) return;

    router.post(
        route('parties.hote', props.partie.slug),
        { user_id: heritier.id },
        {
            preserveScroll: true,
            onSuccess: () => {
                ouvert.value = false;
            },
        },
    );
};

/**
 * Quelques thèmes pour amorcer, pas une liste fermée.
 *
 * Le champ reste libre : une table a le droit de vouloir une ambiance
 * que personne n'avait prévue, et c'est elle qui paie ses images.
 */
const THEMES = [
    'dark fantasy painting, cinematic lighting, muted earth tones',
    'arcane style, painterly, dramatic rim light, rich colours',
    'cartoon illustration, bold outlines, flat colours',
    'oil painting, classical, warm chiaroscuro',
    'gritty charcoal sketch, high contrast, monochrome',
    'watercolour storybook, soft edges, pastel palette',
];

const form = useForm({
    budget_seance_usd: props.partie.reglages?.budgetSeance ?? 5,
    images_enabled: props.partie.reglages?.images ?? false,
    images_quota_partie: props.partie.reglages?.imagesQuotaPartie ?? 40,
    style_visuel: props.partie.reglages?.styleVisuel ?? '',
    voix_openai_enabled: props.partie.reglages?.voixOpenai ?? true,
    indices_mj: props.partie.reglages?.indicesMj ?? false,
    longueur_narration: props.partie.reglages?.longueurNarration ?? 'long',
    modele_narration: props.partie.reglages?.modeleNarration ?? null,
    // Chaine vide et non `null` : c'est la valeur de l'option « chaque
    // joueur choisit », et un `null` laisserait le select sans selection.
    voix_imposee: props.partie.reglages?.voixImposee ?? '',
    paiement: props.partie.reglages?.paiement ?? 'tour_de_role',
});

/**
 * Les modèles proposés viennent du REGISTRE, jamais d'une liste écrite
 * ici : en activer un ou en retirer un est un geste d'administration, et
 * une liste figée ferait partir un tour vers un modèle qui n'existe plus.
 */
const modeles = computed(() => props.partie.reglages?.modeles ?? []);

/** Qui assume le coût des tours de cette table. */
const PAIEMENTS = [
    {
        valeur: 'tour_de_role',
        libelle: 'À tour de rôle',
        aide: 'Le coût passe d’un joueur à l’autre, en sautant ceux qui n’ont plus de tours.',
    },
    {
        valeur: 'hote',
        libelle: 'Vous seul',
        aide: 'Vous payez chaque tour, quels que soient les tours des autres joueurs.',
    },
];

const paiementChoisi = computed(
    () => PAIEMENTS.find((p) => p.valeur === form.paiement) ?? PAIEMENTS[0],
);

/**
 * Les timbres proposés : ceux du moteur en service, servis à la salle.
 */
const timbres = computed(() => props.partie.voixCatalogue ?? []);

/**
 * Le coût moyen d'un tour, le seul chiffre qui aide à décider.
 *
 * Un total ne dit pas si c'est cher : il dit qu'on a joué. Ce qu'on veut
 * savoir en réglant la longueur du récit, c'est ce que coûtera le tour
 * suivant.
 */
const coutParTour = computed(() => {
    const tours = props.partie.reglages?.toursJoues ?? 0;
    const total = props.partie.reglages?.depensePartie ?? 0;

    return tours > 0 ? (total / tours).toFixed(3) : '·';
});

const LONGUEURS = [
    {
        valeur: 'sobre',
        libelle: 'Sobre',
        aide: 'Trois à six phrases, l’essentiel seulement. Le réglage le moins cher.',
    },
    {
        valeur: 'court',
        libelle: 'Courte',
        aide: 'Autour de 100 mots : ce qu’il faut pour agir, et rien de plus. La table joue vite.',
    },
    {
        valeur: 'moyen',
        libelle: 'Moyenne',
        aide: 'Autour de 200 mots : l’action d’abord, le décor ensuite.',
    },
    {
        valeur: 'long',
        libelle: 'Longue',
        aide: 'Autour de 300 mots, davantage quand la scène est pleine : ambiances, sensations, répliques.',
    },
];

const longueurChoisie = computed(
    () =>
        LONGUEURS.find((l) => l.valeur === form.longueur_narration) ??
        LONGUEURS.find((l) => l.valeur === 'long'),
);

const enregistrer = () => {
    form.patch(route('parties.reglages', props.partie.slug), {
        preserveScroll: true,
        onSuccess: () => (ouvert.value = false),
    });
};
</script>

<template>
    <div v-if="reglages">
        <button
            type="button"
            class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
            :aria-expanded="ouvert"
            title="Réglages de la partie"
            @click="ouvert = true"
        >
            Réglages
        </button>

        <!-- UNE MODALE, et non plus un menu déroulant.
             Il y a ici dix réglages, chacun avec sa raison d'être écrite à
             côté : un panneau de 320 px accroché au coin de l'écran les
             tassait, et la moitié des explications se lisait sur trois
             lignes. Une décision qui dépense mérite qu'on éteigne le reste
             de la salle le temps de la prendre. -->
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
                    aria-label="Réglages de la partie"
                >
                    <!-- Chaud et non gris : on éteint la salle, on ne la
                         remplace pas par un écran de système. -->
                    <div
                        class="absolute inset-0 bg-encre-950/70 backdrop-blur-[2px]"
                        @click="ouvert = false"
                    ></div>

                    <Transition
                        appear
                        enter-active-class="transition duration-200 ease-out"
                        enter-from-class="opacity-0 translate-y-3 scale-[0.98]"
                    >
                        <div
                            class="feuille grain-papier defilement-discret relative max-h-[85vh] w-full max-w-lg overflow-y-auto p-6"
                        >
                            <span
                                class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-transparent via-laiton-400 to-transparent"
                                aria-hidden="true"
                            ></span>

                            <button
                                type="button"
                                class="absolute right-4 top-4 rounded p-1 text-stone-400 transition hover:text-stone-800 dark:text-stone-500 dark:hover:text-stone-200"
                                aria-label="Fermer les réglages"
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

                            <h2 class="titre-ouvrage text-xl">
                                Réglages de la partie
                            </h2>
                            <p
                                class="mt-1 text-sm leading-relaxed text-stone-500 dark:text-stone-400"
                            >
                                Tout vaut pour toute la table, dès le prochain
                                tour.
                            </p>

                            <!-- Une table facturée se pilote en TOURS : les
                                 dollars sont notre coût de revient, pas une
                                 information de jeu. La jauge dit ce qui
                                 reste, et où recharger. -->
                            <div
                                v-if="reglages.bourse"
                                class="mt-4 rounded-md border border-parchemin-200 bg-parchemin-100/50 p-3 dark:border-encre-700 dark:bg-encre-800/50"
                            >
                                <div
                                    class="flex items-baseline justify-between gap-2"
                                >
                                    <span class="mention">Bourse</span>
                                    <span
                                        class="font-mono tabular-nums text-stone-900 dark:text-stone-100"
                                    >
                                        {{ reglages.bourse.tours }}
                                        {{
                                            reglages.bourse.tours > 1
                                                ? 'tours'
                                                : 'tour'
                                        }}
                                    </span>
                                </div>
                                <div
                                    v-if="reglages.bourse.dotation > 0"
                                    class="mt-2 h-1.5 overflow-hidden rounded-full bg-parchemin-200 dark:bg-encre-700"
                                >
                                    <div
                                        class="h-full rounded-full bg-laiton-500"
                                        :style="{
                                            width:
                                                Math.min(
                                                    100,
                                                    (reglages.bourse.tours /
                                                        reglages.bourse
                                                            .dotation) *
                                                        100,
                                                ) + '%',
                                        }"
                                    ></div>
                                </div>
                                <p
                                    class="mt-2 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
                                >
                                    Chaque tour de table en dépense un, la fiche
                                    et l'ouverture aussi.
                                    <Link
                                        :href="route('boutique')"
                                        class="underline underline-offset-2"
                                        >La boutique</Link
                                    >
                                    permet de recharger.
                                </p>

                                <!-- Qui paie, modifiable en séance : une
                                     table dont la cagnotte s'épuise doit
                                     pouvoir basculer sur l'hôte sans
                                     recréer la partie. -->
                                <div
                                    class="mt-3 border-t border-parchemin-200 pt-2 dark:border-encre-700"
                                >
                                    <span class="mention">Qui paie</span>
                                    <div class="mt-1.5 flex gap-1.5">
                                        <button
                                            v-for="p in PAIEMENTS"
                                            :key="p.valeur"
                                            type="button"
                                            class="flex-1 rounded-md border px-2 py-1.5 text-xs transition"
                                            :class="
                                                form.paiement === p.valeur
                                                    ? 'border-laiton-400 bg-parchemin-100 text-stone-900 dark:border-laiton-600 dark:bg-encre-700 dark:text-stone-100'
                                                    : 'border-parchemin-200 text-stone-500 hover:text-stone-800 dark:border-encre-700 dark:text-stone-400 dark:hover:text-stone-200'
                                            "
                                            :aria-pressed="
                                                form.paiement === p.valeur
                                            "
                                            @click="form.paiement = p.valeur"
                                        >
                                            {{ p.libelle }}
                                        </button>
                                    </div>
                                    <span
                                        class="mt-1.5 block text-xs leading-relaxed text-stone-500 dark:text-stone-400"
                                    >
                                        {{ paiementChoisi.aide }}
                                    </span>
                                </div>
                            </div>

                            <!-- CE QUE ÇA COÛTE, à côté de ce qui le fait
                                 coûter. Le chiffre n'existait que dans
                                 l'administration : on réglait la longueur
                                 du récit et le modèle du MJ sans jamais
                                 voir ce qu'ils produisent. -->
                            <div
                                v-else
                                class="mt-4 grid grid-cols-3 gap-2 rounded-md border border-parchemin-200 bg-parchemin-100/50 p-2 text-center dark:border-encre-700 dark:bg-encre-800/50"
                            >
                                <div>
                                    <span class="mention block">Séance</span>
                                    <span
                                        class="block font-mono tabular-nums text-stone-900 dark:text-stone-100"
                                    >
                                        {{ reglages.depenseSeance ?? 0 }} $
                                    </span>
                                </div>
                                <div>
                                    <span class="mention block">Partie</span>
                                    <span
                                        class="block font-mono tabular-nums text-stone-900 dark:text-stone-100"
                                    >
                                        {{ reglages.depensePartie ?? 0 }} $
                                    </span>
                                </div>
                                <div>
                                    <span class="mention block">Par tour</span>
                                    <span
                                        class="block font-mono tabular-nums text-stone-900 dark:text-stone-100"
                                    >
                                        {{ coutParTour }} $
                                    </span>
                                </div>
                            </div>
                            <p
                                v-if="!reglages.bourse"
                                class="mt-1 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
                            >
                                La séance repart à zéro après chaque pause.
                                C'est elle que borne le budget.
                            </p>

                            <!-- LA NARRATION EN PREMIER : c'est elle qui décide du prix
                 d'un tour, la sortie faisant 60 à 80 % du coût, et c'est
                 aussi elle qu'une table veut ajuster après une heure de
                 jeu. Elle n'existait qu'à la création. -->
                            <fieldset
                                class="mt-5 border-t border-parchemin-200 pt-4 dark:border-encre-700"
                            >
                                <legend class="mention">Narration</legend>

                                <label class="mt-2 block">
                                    <span
                                        class="text-sm text-stone-700 dark:text-stone-300"
                                    >
                                        Longueur
                                    </span>
                                    <div class="mt-1.5 flex gap-1.5">
                                        <button
                                            v-for="l in LONGUEURS"
                                            :key="l.valeur"
                                            type="button"
                                            class="flex-1 rounded-md border px-2 py-1.5 text-sm transition"
                                            :class="
                                                form.longueur_narration ===
                                                l.valeur
                                                    ? 'border-laiton-400 bg-parchemin-100 text-stone-900 dark:border-laiton-600 dark:bg-encre-700 dark:text-stone-100'
                                                    : 'border-parchemin-200 text-stone-500 hover:text-stone-800 dark:border-encre-700 dark:text-stone-400 dark:hover:text-stone-200'
                                            "
                                            :aria-pressed="
                                                form.longueur_narration ===
                                                l.valeur
                                            "
                                            @click="
                                                form.longueur_narration =
                                                    l.valeur
                                            "
                                        >
                                            {{ l.libelle }}
                                        </button>
                                    </div>
                                    <span
                                        class="mt-1.5 block text-xs leading-relaxed text-stone-500 dark:text-stone-400"
                                    >
                                        {{ longueurChoisie.aide }}
                                    </span>
                                </label>

                                <label v-if="modeles.length" class="mt-4 block">
                                    <span
                                        class="text-sm text-stone-700 dark:text-stone-300"
                                    >
                                        Modèle du maître du jeu
                                    </span>
                                    <select
                                        v-model="form.modele_narration"
                                        class="mt-1 block w-full rounded-md border-parchemin-200 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                                    >
                                        <option
                                            v-for="m in modeles"
                                            :key="m.id"
                                            :value="m.id"
                                        >
                                            {{ m.nom
                                            }}{{ m.defaut ? ' (défaut)' : '' }}
                                        </option>
                                    </select>
                                    <span
                                        class="mt-1.5 block text-xs leading-relaxed text-stone-500 dark:text-stone-400"
                                    >
                                        Un modèle moins cher change aussi le ton
                                        du récit.
                                    </span>
                                </label>
                            </fieldset>

                            <!-- Le budget AVANT les interrupteurs : c'est le seul
                 réglage d'ici qui débloque une table arrêtée, et le
                 message de refus promet qu'il s'ajuste là. Une table
                 facturée n'a pas de budget en dollars : sa borne est la
                 bourse. -->
                            <label
                                v-if="reglages.budgetSeance !== null"
                                class="mt-4 block"
                            >
                                <span
                                    class="text-xs text-stone-700 dark:text-stone-300"
                                >
                                    Budget de la séance (USD)
                                </span>
                                <input
                                    v-model="form.budget_seance_usd"
                                    type="number"
                                    step="0.5"
                                    min="0"
                                    max="100"
                                    class="mt-1 block w-full rounded-md border-parchemin-200 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                                />
                                <span
                                    class="mt-1 block text-xs text-stone-500 dark:text-stone-400"
                                >
                                    Atteint, le tour reste ouvert : relevez le
                                    budget, puis relancez la résolution.
                                </span>
                            </label>

                            <label class="mt-3 flex items-start gap-2">
                                <input
                                    type="checkbox"
                                    v-model="form.images_enabled"
                                    :disabled="!reglages.imagesDisponibles"
                                    class="mt-0.5 rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 disabled:opacity-40 dark:border-encre-700"
                                />
                                <span
                                    class="text-xs text-stone-700 dark:text-stone-300"
                                    :class="{
                                        'opacity-50':
                                            !reglages.imagesDisponibles,
                                    }"
                                >
                                    Illustrations des moments forts
                                    <span
                                        class="block text-stone-500 dark:text-stone-400"
                                    >
                                        Proposée par le MJ aux grands moments.
                                        Facturée à l'image.
                                    </span>
                                    <span
                                        v-if="!reglages.imagesDisponibles"
                                        class="block text-amber-800 dark:text-amber-300"
                                    >
                                        Indisponible : coupé par
                                        l'administration, ou aucune clé OpenAI
                                        sur le serveur.
                                    </span>
                                </span>
                            </label>

                            <!-- Les réglages des images, sous leur interrupteur et
                 seulement quand il est allumé : les montrer éteints
                 ferait régler un module qui ne produit rien. -->
                            <div
                                v-if="form.images_enabled"
                                class="mt-2 space-y-3 border-l-2 border-parchemin-200 pl-3 dark:border-encre-700"
                            >
                                <label class="block">
                                    <span
                                        class="text-xs text-stone-700 dark:text-stone-300"
                                    >
                                        Illustrations pour toute la partie
                                    </span>
                                    <input
                                        v-model="form.images_quota_partie"
                                        type="number"
                                        min="0"
                                        max="500"
                                        class="mt-1 block w-full rounded-md border-parchemin-200 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                                    />
                                    <span
                                        class="mt-1 block text-xs text-stone-500 dark:text-stone-400"
                                    >
                                        {{ reglages.imagesFaites }} déjà
                                        produite(s). Zéro : sans plafond.
                                    </span>
                                </label>

                                <label class="block">
                                    <span
                                        class="text-xs text-stone-700 dark:text-stone-300"
                                    >
                                        Thème des illustrations
                                    </span>
                                    <input
                                        v-model="form.style_visuel"
                                        type="text"
                                        list="themes-images"
                                        placeholder="dark fantasy painting, cinematic lighting"
                                        class="mt-1 block w-full rounded-md border-parchemin-200 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                                    />
                                    <datalist id="themes-images">
                                        <option
                                            v-for="theme in THEMES"
                                            :key="theme"
                                            :value="theme"
                                        />
                                    </datalist>
                                    <span
                                        class="mt-1 block text-xs text-stone-500 dark:text-stone-400"
                                    >
                                        Ajouté à chaque demande du MJ. En
                                        anglais de préférence.
                                    </span>
                                </label>
                            </div>

                            <label class="mt-3 flex items-start gap-2">
                                <input
                                    type="checkbox"
                                    v-model="form.voix_openai_enabled"
                                    :disabled="!reglages.voixOpenaiDisponible"
                                    class="mt-0.5 rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 disabled:opacity-40 dark:border-encre-700"
                                />
                                <span
                                    class="text-xs text-stone-700 dark:text-stone-300"
                                    :class="{
                                        'opacity-50':
                                            !reglages.voixOpenaiDisponible,
                                    }"
                                >
                                    Voix du MJ jouée (payante)
                                    <span
                                        class="block text-stone-500 dark:text-stone-400"
                                    >
                                        Décochée, la voix locale gratuite prend
                                        le relais pour toute la table.
                                    </span>
                                    <span
                                        v-if="!reglages.voixOpenaiDisponible"
                                        class="block text-amber-800 dark:text-amber-300"
                                    >
                                        Indisponible sur ce serveur.
                                    </span>
                                </span>
                            </label>

                            <label
                                v-if="
                                    reglages.voixOpenaiDisponible &&
                                    timbres.length
                                "
                                class="mt-3 block"
                            >
                                <span
                                    class="text-sm text-stone-700 dark:text-stone-300"
                                >
                                    Timbre imposé à la table
                                </span>
                                <select
                                    v-model="form.voix_imposee"
                                    class="mt-1 block w-full rounded-md border-parchemin-200 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                                >
                                    <option value="">
                                        Chaque joueur choisit le sien
                                    </option>
                                    <option
                                        v-for="t in timbres"
                                        :key="t.id"
                                        :value="t.id"
                                    >
                                        {{ t.libelle }}
                                    </option>
                                </select>
                                <span
                                    class="mt-1.5 block text-xs leading-relaxed text-stone-500 dark:text-stone-400"
                                >
                                    Le vrai levier d'économie : chaque timbre
                                    paie sa propre synthèse du même texte.
                                </span>
                            </label>

                            <label class="mt-3 flex items-start gap-2">
                                <input
                                    type="checkbox"
                                    v-model="form.indices_mj"
                                    class="mt-0.5 rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 dark:border-encre-700"
                                />
                                <span
                                    class="text-xs text-stone-700 dark:text-stone-300"
                                >
                                    Indices du MJ
                                    <span
                                        class="block text-stone-500 dark:text-stone-400"
                                    >
                                        Décochée, le MJ ne suggère jamais quoi
                                        faire. Cochée, il glisse une piste quand
                                        la table piétine.
                                    </span>
                                </span>
                            </label>

                            <div
                                v-if="heritiersPossibles.length"
                                class="mt-5 border-t border-parchemin-200 pt-4 dark:border-encre-700"
                            >
                                <span class="mention block">Hospitalité</span>
                                <span
                                    class="mt-1 block text-xs leading-relaxed text-stone-500 dark:text-stone-400"
                                >
                                    Confier la table : l'autre joueur devient
                                    l'hôte, vous restez à la table.
                                </span>
                                <div class="mt-2 flex items-center gap-2">
                                    <select
                                        v-model="heritierId"
                                        class="block w-full rounded-md border-parchemin-200 text-sm shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                                        aria-label="Joueur à qui confier la table"
                                    >
                                        <option value="">
                                            Choisir un joueur…
                                        </option>
                                        <option
                                            v-for="j in heritiersPossibles"
                                            :key="j.id"
                                            :value="j.id"
                                        >
                                            {{ j.nom }}
                                        </option>
                                    </select>
                                    <button
                                        type="button"
                                        class="shrink-0 rounded-md border border-parchemin-200 px-3 py-1.5 text-sm text-stone-600 transition hover:border-laiton-400 hover:text-stone-900 disabled:cursor-not-allowed disabled:opacity-40 dark:border-encre-700 dark:text-stone-400 dark:hover:border-laiton-500 dark:hover:text-stone-200"
                                        :disabled="!heritierId"
                                        @click="confier"
                                    >
                                        Confier
                                    </button>
                                </div>
                            </div>

                            <div
                                class="mt-6 flex justify-end gap-2 border-t border-parchemin-200 pt-4 dark:border-encre-700"
                            >
                                <button
                                    type="button"
                                    class="rounded-md px-3 py-1.5 text-sm text-stone-600 transition hover:text-stone-900 dark:text-stone-400 dark:hover:text-stone-200"
                                    @click="ouvert = false"
                                >
                                    Annuler
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md bg-stone-800 px-4 py-1.5 text-sm text-white transition hover:bg-stone-700 disabled:cursor-not-allowed disabled:opacity-40 dark:bg-parchemin-100 dark:text-encre-900 dark:hover:bg-parchemin-50"
                                    :disabled="form.processing"
                                    @click="enregistrer"
                                >
                                    Enregistrer
                                </button>
                            </div>
                        </div>
                    </Transition>
                </div>
            </Transition>
        </Teleport>

        <ModaleDeConfirmation
            :ouverte="confirmation.ouverte.value"
            v-bind="confirmation.options.value"
            @repondre="confirmation.repondre"
        />
    </div>
</template>

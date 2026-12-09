<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import CarteAuTrait from '@/Components/Gravures/CarteAuTrait.vue';
import ClocheDeNotifications from '@/Components/Jeu/ClocheDeNotifications.vue';
import EmblemeMonde from '@/Components/Gravures/EmblemeMonde.vue';
import ModaleDeConfirmation from '@/Components/ModaleDeConfirmation.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useConfirmation } from '@/Composables/useConfirmation';

const props = defineProps({
    parties: Array,
    // Les familles de courriels et le reglage du compte : la cloche de
    // chaque carte affine ce que le compte a deja decide.
    famillesDeNotification: { type: Array, default: () => [] },
    notificationsDuCompte: { type: Object, default: () => ({}) },
    // Les dernieres lignes publiees de la Chronique du monde (section 12),
    // la seule histoire qui franchit la frontiere d'une partie.
    chronique: { type: Array, default: () => [] },
    // La bourse de jetons, en tours. Null : economie eteinte, ou compte
    // administrateur, qui ne paie pas.
    bourse: { type: Object, default: null },
});

/**
 * Supprimer une partie.
 *
 * Réservé au propriétaire par la policy, et annoncé en entier avant d'agir :
 * ce n'est pas la table de celui qui clique, c'est celle de tout le monde.
 * Ce qui survit est dit aussi, parce que c'est contre-intuitif : les coûts
 * restent, pour qu'une facture puisse encore se vérifier, et la Chronique
 * aussi, parce qu'elle appartient aux parties suivantes.
 */
const confirmation = useConfirmation();

const supprimer = async (partie) => {
    // Seul à sa table, l'hôte ne condamne que lui-même : une heure pour se
    // raviser suffit, et le texte ne doit promettre ni courriels ni sept
    // jours qui n'existeront pas.
    const accorde = await confirmation.demander({
        titre: `Supprimer « ${partie.titre} » ?`,
        texte: partie.suppressionRapide
            ? 'Vous êtes seul à cette table : elle attendra une heure à ' +
              'la corbeille, puis le fil, les personnages, le journal et ' +
              'les résumés seront effacés.'
            : 'La partie attendra sept jours à la corbeille, puis le fil, ' +
              'les personnages, le journal et les résumés seront effacés, ' +
              'pour tous les joueurs.',
        detail: partie.suppressionRapide
            ? 'Vous pouvez la restaurer d’ici là, et télécharger vos ' +
              'données avant.'
            : 'Chaque joueur est prévenu par courriel et peut télécharger ' +
              'ses données d’ici là. Vous pourrez restaurer la partie ' +
              'jusqu’au dernier jour.',
        action: 'Supprimer',
        danger: true,
    });

    if (!accorde) return;

    router.delete(route('parties.destroy', partie.slug), {
        preserveScroll: true,
    });
};

/** Ressortir une partie de la corbeille, tant que la purge n'est pas passée. */
const restaurer = (partie) => {
    router.post(
        route('parties.restaurer', partie.slug),
        {},
        { preserveScroll: true },
    );
};

/**
 * Le statut, en petites capitales avec sa pastille.
 *
 * Le vert d'usine est devenu le lierre du Seuil : la dernière couleur
 * froide du registre a disparu. La pause porte le laiton sombre, pas la
 * cire : une table en pause n'est pas en danger.
 */
const TONS = {
    brouillon: 'text-stone-500 dark:text-stone-500',
    en_cours: 'text-lierre-600 dark:text-lierre-400',
    en_pause: 'text-laiton-600 dark:text-laiton-400',
    terminee: 'text-stone-400 dark:text-stone-600',
};

/** Le filet de tranche, à gauche de la carte : la couleur de l'état. */
const TRANCHES = {
    brouillon: 'bg-laiton-300 dark:bg-laiton-700',
    en_cours: 'bg-lierre-500',
    en_pause: 'bg-laiton-500',
    terminee: 'bg-stone-300 dark:bg-stone-700',
};

/** La pastille reprend la tranche : deux formes, une seule vérité. */
const PASTILLES = {
    brouillon: 'bg-stone-400',
    en_cours: 'bg-lierre-500',
    en_pause: 'bg-laiton-500',
    terminee: 'bg-stone-400 dark:bg-stone-600',
};

/**
 * Les onglets du registre, comme les canaux du composeur en salle : un
 * souligné de laiton, pas des boutons. La pause vit avec « En cours »,
 * c'est une table active qui reprend souffle.
 */
const ONGLETS = [
    { cle: 'toutes', libelle: 'Toutes', statuts: null },
    { cle: 'actives', libelle: 'En cours', statuts: ['en_cours', 'en_pause'] },
    { cle: 'brouillons', libelle: 'Brouillons', statuts: ['brouillon'] },
    { cle: 'terminees', libelle: 'Terminées', statuts: ['terminee'] },
    // La corbeille ne se mélange plus au registre : une table qu'on vient
    // de condamner n'a rien à faire sous les yeux à chaque visite. Son
    // onglet n'existe que si quelque chose s'y trouve.
    { cle: 'corbeille', libelle: 'Corbeille', statuts: null },
];

const filtre = ref('toutes');

const enCorbeille = computed(() => props.parties.filter((p) => p.enCorbeille));

/**
 * Les onglets n'apparaissent que s'ils trient vraiment : avec un seul
 * état représenté, une rangée de filtres est du décor qui ne filtre rien.
 * La corbeille fait exception : dès qu'elle contient quelque chose, son
 * onglet doit exister, sinon ces parties seraient introuvables.
 */
const ongletsUtiles = computed(() => {
    const vivantes = props.parties.filter((p) => !p.enCorbeille);
    const presents = new Set(vivantes.map((p) => p.statutCle));

    if (presents.size < 2 && enCorbeille.value.length === 0) return [];

    return ONGLETS.filter((o) => {
        if (o.cle === 'corbeille') return enCorbeille.value.length > 0;

        return o.statuts === null || o.statuts.some((s) => presents.has(s));
    });
});

const partiesVisibles = computed(() => {
    if (filtre.value === 'corbeille') return enCorbeille.value;

    // Par défaut, la corbeille est masquée partout, « Toutes » comprise.
    const vivantes = props.parties.filter((p) => !p.enCorbeille);
    const onglet = ONGLETS.find((o) => o.cle === filtre.value);

    if (!onglet || onglet.statuts === null) return vivantes;

    return vivantes.filter((p) => onglet.statuts.includes(p.statutCle));
});

/**
 * La partie a reprendre : la plus recente des tables vivantes. La liste
 * arrive triee par derniere seance, la premiere active est donc la bonne.
 * Le bandeau n'existe que s'il y a plusieurs parties : avec une seule,
 * il repeterait la carte juste en dessous.
 */
const aReprendre = computed(() =>
    props.parties.length > 1
        ? props.parties.find(
              (p) =>
                  ['en_cours', 'en_pause'].includes(p.statutCle) &&
                  !p.enCorbeille,
          )
        : null,
);

/** Le destin d'une entree de Chronique, dans la teinte de sa gravite. */
const DESTINS = {
    mort: 'text-cire-600 dark:text-cire-400',
    perdu: 'text-cire-600 dark:text-cire-400',
    vivant: 'text-lierre-600 dark:text-lierre-400',
    disparu: 'text-stone-500 dark:text-stone-400',
    exil: 'text-stone-500 dark:text-stone-400',
};
</script>

<template>
    <Head title="Mes parties" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="titre-ouvrage text-2xl">Mes parties</h1>
                <div class="flex flex-wrap items-center gap-3">
                    <!-- La bourse, en tours et non en jetons : 1 jeton =
                         1 tour avec le modèle des abonnés, et « 320 tours »
                         se comprend sans mode d'emploi. Elle mène à la
                         boutique. -->
                    <Link
                        v-if="bourse"
                        :href="route('boutique')"
                        class="mention inline-flex items-center gap-1.5 rounded-md border border-laiton-400/50 px-3 py-1.5 transition hover:border-laiton-400 hover:bg-parchemin-50 dark:border-laiton-600/50 dark:hover:bg-encre-800"
                        title="Votre bourse : chaque tour de table en dépense un. La boutique permet de recharger."
                    >
                        {{ bourse.tours }}
                        {{ bourse.tours > 1 ? 'tours' : 'tour' }}
                        <span aria-hidden="true">·</span>
                        Boutique
                    </Link>
                    <!-- Le sceau de laiton : la même identité que tous les
                         « Créer » de l'application, là où vivait un bouton
                         gris d'avant La Veillée. -->
                    <Link
                        :href="route('parties.create')"
                        class="inline-flex items-center justify-center rounded-md border border-laiton-600 bg-gradient-to-b from-laiton-500 to-laiton-600 px-4 py-2 text-sm font-semibold text-parchemin-50 shadow-sm transition hover:from-laiton-400 hover:to-laiton-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 focus-visible:ring-offset-2 active:from-laiton-600 active:to-laiton-700 dark:border-laiton-500 dark:from-laiton-400 dark:to-laiton-500 dark:text-encre-950 dark:hover:from-laiton-300 dark:hover:to-laiton-400"
                    >
                        Créer une partie
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div
                class="mx-auto px-4 sm:px-6 lg:px-8"
                :class="chronique.length ? 'max-w-5xl' : 'max-w-4xl'"
            >
                <!-- La Chronique tient la marge, comme le journal tient la
                     sienne en salle : le registre reste la colonne maitresse. -->
                <div
                    :class="
                        chronique.length
                            ? 'lg:grid lg:grid-cols-[minmax(0,1fr),19rem] lg:items-start lg:gap-8'
                            : ''
                    "
                >
                    <div class="min-w-0">
                        <!-- Première visite : la carte au trait, et ce qu'il faut
                     faire. On ne laisse pas l'écran vide sans direction. -->
                        <div
                            v-if="parties.length === 0"
                            class="feuille grain-papier animate-apparait px-6 py-14 text-center"
                        >
                            <CarteAuTrait
                                class="mx-auto h-24 w-auto text-laiton-500 dark:text-laiton-400"
                            />
                            <h2 class="titre-ouvrage mt-5 text-xl">
                                La table est encore vide
                            </h2>
                            <p
                                class="mx-auto mt-3 max-w-sm text-sm leading-relaxed text-stone-600 dark:text-stone-400"
                            >
                                Créez une partie, invitez vos joueurs avec un
                                lien, et chacun décrira son personnage. Le MJ
                                écrira la scène d'ouverture quand tout le monde
                                sera prêt.
                            </p>
                            <Link
                                :href="route('parties.create')"
                                class="mt-6 inline-flex items-center justify-center rounded-md border border-laiton-600 bg-gradient-to-b from-laiton-500 to-laiton-600 px-4 py-2 text-sm font-semibold text-parchemin-50 shadow-sm transition hover:from-laiton-400 hover:to-laiton-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 focus-visible:ring-offset-2 dark:border-laiton-500 dark:from-laiton-400 dark:to-laiton-500 dark:text-encre-950 dark:hover:from-laiton-300 dark:hover:to-laiton-400"
                            >
                                Créer ma première partie
                            </Link>
                        </div>

                        <template v-else>
                            <!-- La table vivante la plus récente, mise en main : une
                         séance commence par « on reprend », pas par une
                         recherche dans la liste. -->
                            <Link
                                v-if="aReprendre"
                                :href="route('parties.show', aReprendre.slug)"
                                class="feuille grain-papier group/reprendre mb-6 flex items-stretch overflow-hidden transition hover:-translate-y-0.5 hover:border-laiton-300 dark:hover:border-laiton-700"
                            >
                                <span
                                    class="w-1 shrink-0 bg-lierre-500"
                                    aria-hidden="true"
                                ></span>
                                <span
                                    class="flex w-16 shrink-0 items-center justify-center border-r border-parchemin-200 bg-parchemin-100/60 text-laiton-600 dark:border-encre-700 dark:bg-encre-900/50 dark:text-laiton-400 max-sm:hidden"
                                    aria-hidden="true"
                                >
                                    <EmblemeMonde
                                        :systeme="aReprendre.systeme"
                                        class="h-7 w-9"
                                    />
                                </span>
                                <span class="block min-w-0 flex-1 px-5 py-4">
                                    <span class="mention block">Reprendre</span>
                                    <span
                                        class="titre-ouvrage mt-0.5 block text-lg"
                                    >
                                        {{ aReprendre.titre }}
                                    </span>
                                    <span
                                        class="mt-0.5 block text-xs italic text-stone-500 dark:text-stone-400"
                                    >
                                        {{
                                            aReprendre.derniereSeance
                                                ? `Dernière séance ${aReprendre.derniereSeance}`
                                                : 'La scène d’ouverture vous attend'
                                        }}
                                    </span>
                                </span>
                                <span
                                    class="flex items-center pr-5 text-laiton-500 transition group-hover/reprendre:translate-x-0.5 group-hover/reprendre:text-laiton-400"
                                    aria-hidden="true"
                                >
                                    <svg
                                        class="h-5 w-5"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.6"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <path d="M5 12h14M13 6l6 6-6 6" />
                                    </svg>
                                </span>
                            </Link>

                            <!-- Les onglets du registre. Des boutons, pas des liens :
                         le tri est une affaire d'affichage, il ne recharge
                         rien. -->
                            <div
                                v-if="ongletsUtiles.length"
                                class="mb-5 flex gap-6 border-b border-parchemin-200 text-sm dark:border-encre-700"
                                role="tablist"
                                aria-label="Filtrer les parties"
                            >
                                <button
                                    v-for="onglet in ongletsUtiles"
                                    :key="onglet.cle"
                                    type="button"
                                    role="tab"
                                    :aria-selected="filtre === onglet.cle"
                                    class="onglet-registre relative pb-2 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500"
                                    :class="
                                        filtre === onglet.cle
                                            ? 'est-actif text-stone-900 dark:text-stone-100'
                                            : 'text-stone-500 hover:text-stone-700 dark:text-stone-400 dark:hover:text-stone-200'
                                    "
                                    @click="filtre = onglet.cle"
                                >
                                    {{ onglet.libelle }}
                                </button>
                            </div>

                            <ul class="space-y-3">
                                <li
                                    v-for="partie in partiesVisibles"
                                    :key="partie.id"
                                    class="group/carte relative"
                                >
                                    <Link
                                        :href="
                                            route('parties.show', partie.slug)
                                        "
                                        class="feuille grain-papier group relative flex overflow-hidden transition hover:-translate-y-0.5 hover:border-laiton-300 dark:hover:border-laiton-700"
                                    >
                                        <!-- La tranche du dossier : on reconnaît
                                     l'état d'une partie du coin de l'œil,
                                     avant d'avoir lu son nom. -->
                                        <span
                                            class="w-1 shrink-0 opacity-70 transition group-hover:opacity-100"
                                            :class="
                                                TRANCHES[partie.statutCle] ??
                                                TRANCHES.brouillon
                                            "
                                            aria-hidden="true"
                                        ></span>

                                        <!-- L'emblème du monde, au trait : le
                                     registre reconnaît un jeu à sa figure
                                     avant de lire son nom. -->
                                        <span
                                            class="flex w-16 shrink-0 items-center justify-center border-r border-parchemin-200 bg-parchemin-100/60 text-laiton-600 transition group-hover:text-laiton-500 dark:border-encre-700 dark:bg-encre-900/50 dark:text-laiton-400 max-sm:hidden"
                                            aria-hidden="true"
                                        >
                                            <EmblemeMonde
                                                :systeme="partie.systeme"
                                                class="h-7 w-9"
                                            />
                                        </span>

                                        <span class="block min-w-0 flex-1 p-5">
                                            <span
                                                class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1"
                                            >
                                                <span
                                                    class="titre-ouvrage block text-lg transition group-hover:text-stone-700 dark:group-hover:text-white"
                                                >
                                                    {{ partie.titre }}
                                                </span>
                                                <span
                                                    class="mention"
                                                    :class="
                                                        TONS[
                                                            partie.statutCle
                                                        ] ?? TONS.brouillon
                                                    "
                                                >
                                                    <span
                                                        class="me-1.5 inline-block h-1.5 w-1.5 rounded-full align-[1.5px]"
                                                        :class="
                                                            PASTILLES[
                                                                partie.statutCle
                                                            ] ??
                                                            PASTILLES.brouillon
                                                        "
                                                        aria-hidden="true"
                                                    ></span>
                                                    {{ partie.statut }}
                                                </span>
                                            </span>

                                            <span
                                                class="mt-2 block text-sm text-stone-600 dark:text-stone-400"
                                            >
                                                {{ partie.regles }}
                                                <span class="text-laiton-400"
                                                    >·</span
                                                >
                                                {{ partie.joueurs }}
                                                {{
                                                    partie.joueurs > 1
                                                        ? 'joueurs'
                                                        : 'joueur'
                                                }}
                                                <template
                                                    v-if="
                                                        partie.role === 'hote'
                                                    "
                                                >
                                                    <span
                                                        class="text-laiton-400"
                                                        >·</span
                                                    >
                                                    vous êtes l'hôte
                                                </template>
                                            </span>

                                            <span
                                                class="mt-1 block text-xs italic text-stone-400 dark:text-stone-600"
                                            >
                                                {{
                                                    partie.derniereSeance
                                                        ? `Dernière séance ${partie.derniereSeance}`
                                                        : 'Jamais jouée'
                                                }}
                                            </span>

                                            <!-- L'échéance se voit de tous :
                                                 chaque joueur doit savoir que
                                                 ses données ont une date. -->
                                            <span
                                                v-if="partie.enCorbeille"
                                                class="mt-2 block text-xs font-medium text-cire-600 dark:text-cire-400"
                                            >
                                                À la corbeille : suppression le
                                                {{ partie.suppressionLe }}.
                                                Téléchargez vos données d'ici
                                                là.
                                            </span>
                                        </span>
                                    </Link>

                                    <span
                                        class="absolute bottom-4 right-4 flex items-center gap-2"
                                    >
                                        <!-- La cloche de la table : chacun
                                             choisit ce qu'elle lui écrira,
                                             et seulement pour lui. -->
                                        <ClocheDeNotifications
                                            :partie="partie"
                                            :familles="famillesDeNotification"
                                            :choix-du-compte="
                                                notificationsDuCompte
                                            "
                                        />

                                        <!-- Le livre se relie À TOUT MOMENT,
                                             et pas seulement sur une
                                             histoire close : une campagne
                                             de trois mois se relit en cours
                                             de route. C'est le souvenir
                                             qu'on montre, donc il passe
                                             devant tout le reste. -->
                                        <a
                                            v-if="
                                                partie.statutCle !== 'brouillon'
                                            "
                                            :href="
                                                route(
                                                    'parties.livre',
                                                    partie.slug,
                                                )
                                            "
                                            target="_blank"
                                            rel="noopener"
                                            class="rounded border border-laiton-500/50 bg-parchemin-50/80 px-2.5 py-1 text-xs font-medium text-laiton-600 transition hover:border-laiton-500 dark:bg-encre-900/70 dark:text-laiton-400"
                                        >
                                            Le livre
                                        </a>
                                        <!-- L'export JSON est la portabilité
                                             promise par la page de
                                             confidentialité, pas un souvenir :
                                             il reste discret, derrière le
                                             livre, et ne sort qu'au survol ou
                                             quand la corbeille presse. -->
                                        <a
                                            :href="
                                                route(
                                                    'parties.export',
                                                    partie.slug,
                                                )
                                            "
                                            class="rounded border border-parchemin-200 bg-parchemin-50/80 px-2.5 py-1 text-xs text-stone-500 transition hover:border-laiton-400 hover:text-laiton-600 focus-visible:opacity-100 dark:border-encre-700 dark:bg-encre-900/70 dark:text-stone-500 dark:hover:border-laiton-500 dark:hover:text-laiton-400"
                                            :class="
                                                partie.enCorbeille
                                                    ? ''
                                                    : 'opacity-0 group-hover/carte:opacity-100 max-sm:opacity-100'
                                            "
                                        >
                                            Mes données
                                        </a>
                                        <button
                                            v-if="partie.peutRestaurer"
                                            type="button"
                                            class="rounded border border-lierre-500/50 bg-parchemin-50/80 px-2.5 py-1 text-xs font-medium text-lierre-600 transition hover:border-lierre-500 hover:text-lierre-700 dark:bg-encre-900/70 dark:text-lierre-400 dark:hover:text-lierre-300"
                                            @click="restaurer(partie)"
                                        >
                                            Restaurer
                                        </button>
                                        <button
                                            v-if="partie.peutSupprimer"
                                            type="button"
                                            class="rounded border border-parchemin-200 bg-parchemin-50/80 px-2.5 py-1 text-xs text-stone-500 opacity-0 transition hover:border-cire-400 hover:text-cire-600 focus-visible:opacity-100 group-hover/carte:opacity-100 dark:border-encre-700 dark:bg-encre-900/70 dark:text-stone-500 dark:hover:border-cire-500 dark:hover:text-cire-400 max-sm:opacity-100"
                                            @click="supprimer(partie)"
                                        >
                                            Supprimer
                                        </button>
                                    </span>
                                </li>
                            </ul>

                            <!-- Un filtre qui ne rend rien le dit, au lieu de
                         laisser croire que les parties ont disparu. -->
                            <p
                                v-if="partiesVisibles.length === 0"
                                class="py-10 text-center text-sm italic text-stone-500 dark:text-stone-400"
                            >
                                Aucune partie dans cet état.
                            </p>
                        </template>
                    </div>

                    <!-- La Chronique du monde (§12) : ce que les personnages
                         d'avant ont laissé aux tables suivantes. C'est la
                         seule histoire qui traverse les parties, et la voir
                         ici rappelle que ce qu'on joue laisse une trace. -->
                    <aside
                        v-if="chronique.length"
                        class="feuille grain-papier exlibris relative mt-8 p-5 lg:mt-0"
                        aria-label="La Chronique du monde"
                    >
                        <h2 class="mention">La Chronique du monde</h2>
                        <p
                            class="mt-1.5 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
                        >
                            Ce que les personnages d'avant ont laissé aux tables
                            qui jouent après eux.
                        </p>

                        <ul class="mt-4 space-y-3">
                            <li
                                v-for="entree in chronique"
                                :key="entree.id"
                                class="border-t border-parchemin-200 pt-3 first:border-t-0 first:pt-0 dark:border-encre-700"
                            >
                                <p
                                    class="flex flex-wrap items-baseline justify-between gap-x-2"
                                >
                                    <span class="titre-ouvrage text-sm">
                                        {{ entree.nom }}
                                    </span>
                                    <span
                                        class="mention"
                                        :class="DESTINS[entree.destinCle] ?? ''"
                                    >
                                        {{ entree.destin }}
                                    </span>
                                </p>
                                <p
                                    v-if="entree.peuple"
                                    class="text-xs text-stone-500 dark:text-stone-500"
                                >
                                    {{ entree.peuple }}
                                </p>
                                <p
                                    class="mt-1 line-clamp-3 text-xs leading-relaxed text-stone-600 dark:text-stone-400"
                                >
                                    {{ entree.actes }}
                                </p>
                            </li>
                        </ul>

                        <Link
                            :href="route('chronique.index')"
                            class="mt-4 block text-right text-xs text-laiton-600 underline underline-offset-2 transition hover:text-laiton-500 dark:text-laiton-400 dark:hover:text-laiton-300"
                        >
                            Toute la Chronique →
                        </Link>
                    </aside>
                </div>
            </div>
        </div>

        <ModaleDeConfirmation
            :ouverte="confirmation.ouverte.value"
            v-bind="confirmation.options.value"
            @repondre="confirmation.repondre"
        />
    </AuthenticatedLayout>
</template>

<style scoped>
/* Le souligné de laiton des onglets, le même geste que les canaux du
   composeur : il glisse de gauche à droite, 0,25 s, et reste sous l'onglet
   actif. */
.onglet-registre::after {
    content: '';
    position: absolute;
    left: 0;
    bottom: -1px;
    height: 2px;
    width: 0;
    background-color: theme('colors.laiton.500');
    transition: width 0.25s ease-out;
}

.onglet-registre:hover::after,
.onglet-registre.est-actif::after {
    width: 100%;
}

@media (prefers-reduced-motion: reduce) {
    .onglet-registre::after {
        transition: none;
    }
}
</style>

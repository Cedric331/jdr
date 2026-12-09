<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Chandelle from '@/Components/Gravures/Chandelle.vue';
import EmblemeMonde from '@/Components/Gravures/EmblemeMonde.vue';
import Logo from '@/Components/Logo.vue';
import Ornement from '@/Components/Ornement.vue';
import AubergeDuSeuil from '@/Components/Gravures/AubergeDuSeuil.vue';
import BosquetDePins from '@/Components/Gravures/BosquetDePins.vue';
import ConstellationDuDe from '@/Components/Gravures/ConstellationDuDe.vue';
import FeuDeCamp from '@/Components/Gravures/FeuDeCamp.vue';
import PlumeEtEncrier from '@/Components/Gravures/PlumeEtEncrier.vue';
import PoteauIndicateur from '@/Components/Gravures/PoteauIndicateur.vue';
import SerpentDesCartes from '@/Components/Gravures/SerpentDesCartes.vue';
import TourDeGuet from '@/Components/Gravures/TourDeGuet.vue';
import TraceDeRoute from '@/Components/Gravures/TraceDeRoute.vue';
import VoyageurEnMarche from '@/Components/Gravures/VoyageurEnMarche.vue';

/**
 * LA ROUTE DU VOYAGE : le fil qui fait de la page un seul dessin.
 *
 * Chaque section porte un tronçon en coordonnées 0-100, et le x de sortie
 * (y=100) d'une section est le x d'entrée (y=0) de la suivante : les
 * raccords tombent juste à toutes les largeurs. Le contrat, de haut en
 * bas : la tour (12) → 26 → le voyageur → 80 → le poteau → 15 → le feu
 * → 85 → la plume → 30 → la porte de l'auberge, où la route s'arrête.
 */
const ROUTE = {
    heros: 'M12 96 C18 97 22 98 26 100',
    voyageur: 'M26 0 C32 25 16 40 11 62 C8 78 10 88 14 92 C30 97 55 92 80 100',
    poteau: 'M80 0 C86 12 90 30 92 46 C93 60 88 72 70 80 C50 88 30 90 15 100',
    feu: 'M15 0 C12 25 10 45 9 62 C8 74 10 80 14 84 C28 94 55 92 85 100',
    plume: 'M85 0 C88 25 90 45 90 62 C90 76 85 86 65 92 C50 96 40 97 30 100',
    auberge: 'M30 0 C27 20 22 38 18 55 C15 68 13.5 78 12.5 88',
};

/**
 * L'accueil : la couverture du livre.
 *
 * La page est NOCTURNE quel que soit le thème, décision du Seuil
 * (6 décembre 2026) : c'est le seul écran que voient les visiteurs, et il
 * annonce une veillée, pas un tableau de bord. Les pages intérieures, elles,
 * suivent le thème choisi par le joueur.
 *
 * D'un seul écran, elle devient trois temps : la table, la manière d'y
 * jouer, les deux mondes. Elle parle du jeu, jamais de la machinerie.
 */
const page = usePage();

/** La porte publique : fermée, on retombe sur le texte d'invitation. */
const inscriptionOuverte = computed(
    () => page.props.inscriptionOuverte ?? false,
);

/** La chandelle du héros tient le halo : soufflée, la page s'assombrit. */
const bougieAllumee = ref(true);

/**
 * L'entrée en scène : chaque temps de la page apparaît une fois, en fondu,
 * quand il entre dans le champ. Mouvement éteint si le système le demande,
 * et tout est visible d'emblée sans IntersectionObserver.
 */
const temps = ref([]);

let guetteur = null;

onMounted(() => {
    const immobile = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    if (immobile || !('IntersectionObserver' in window)) {
        temps.value.forEach((bloc) => bloc.classList.add('est-visible'));
        return;
    }

    guetteur = new IntersectionObserver(
        (entrees) => {
            entrees.forEach((entree) => {
                if (entree.isIntersecting) {
                    entree.target.classList.add('est-visible');
                    guetteur.unobserve(entree.target);
                }
            });
        },
        { rootMargin: '0px 0px -10% 0px' },
    );

    temps.value.forEach((bloc) => guetteur.observe(bloc));
});

onBeforeUnmount(() => guetteur?.disconnect());

/**
 * Ce que le conteur fait pour la table : du vrai produit, pas des slogans.
 * Chaque carte correspond à une mécanique qui existe (dés serveur, journal
 * et résumés, messages privés, lecture à voix haute).
 */
const VEILLES = [
    {
        cle: 'des',
        titre: 'Les dés ne mentent pas',
        texte:
            'Chaque jet est lancé par le serveur et affiché à toute la ' +
            'table, avec sa difficulté. Jamais inventé, jamais arrangé.',
    },
    {
        cle: 'memoire',
        titre: "Il n'oublie rien",
        texte:
            'Les lieux, les visages et les promesses entrent au journal, ' +
            "et le récit se souvient d'une séance à l'autre, des mois durant.",
    },
    {
        cle: 'secret',
        titre: 'Il garde les secrets',
        texte:
            "Agissez à l'oreille du MJ : la table n'en saura que ce que " +
            'la fiction en montre, au moment où elle le montre.',
    },
    {
        cle: 'voix',
        titre: 'Il raconte à voix haute',
        texte:
            "La narration se lit, et peut s'écouter : le conteur pose sa " +
            'voix sur le récit et joue ses personnages.',
    },
];

/** Les trois temps d'un tour, racontés à qui n'a jamais joué. */
const ETAPES = [
    {
        numero: 'I',
        titre: 'La table se forme',
        texte:
            "L'hôte ouvre une partie et chacun crée son personnage, " +
            'guidé par le maître du jeu.',
    },
    {
        numero: 'II',
        titre: 'Chacun écrit son tour',
        texte:
            "Les actions s'écrivent au tour de table, en public ou à " +
            "l'oreille du MJ.",
    },
    {
        numero: 'III',
        titre: 'Le conteur reprend',
        texte:
            'Le récit arrive, les dés sont lancés par le serveur, ' +
            "l'histoire avance.",
    },
];

/** Quelques braises dans la nuit, posées à la main : un ciel régulier se
 *  verrait, et six points ne valent pas un calcul. */
const ETOILES = [
    { top: '16%', left: '20%', opacity: 0.4 },
    { top: '10%', left: '72%', opacity: 0.35 },
    { top: '28%', left: '85%', opacity: 0.3 },
    { top: '24%', left: '10%', opacity: 0.25 },
    { top: '6%', left: '45%', opacity: 0.2 },
    { top: '34%', left: '64%', opacity: 0.25 },
];
</script>

<template>
    <Head title="Accueil" />

    <div
        class="grain-papier relative min-h-screen overflow-hidden bg-encre-950 text-stone-100"
    >
        <!-- ==================== Premier temps : la table ==================== -->
        <section
            class="relative flex min-h-screen flex-col items-center justify-center px-6 py-16 text-center"
        >
            <!-- La lueur de la chandelle. Elle respire, plus lentement que
                 la flamme ne vacille : deux rythmes désynchronisés font une
                 vraie lumière. -->
            <!-- Bougie soufflée, halo éteint : la lumière vient d'elle. -->
            <div
                class="pointer-events-none absolute left-1/2 top-[38%] h-[26rem] w-[34rem] -translate-x-1/2 -translate-y-1/2 rounded-full bg-amber-500/15 blur-3xl transition-opacity duration-1000"
                :class="
                    bougieAllumee
                        ? 'motion-safe:animate-halo-respire'
                        : 'opacity-10'
                "
                aria-hidden="true"
            ></div>

            <span
                v-for="(etoile, i) in ETOILES"
                :key="i"
                class="pointer-events-none absolute h-0.5 w-0.5 rounded-full bg-laiton-300"
                :style="etoile"
                aria-hidden="true"
            ></span>

            <!-- La route part du pied de la tour. -->
            <TraceDeRoute
                :trace="ROUTE.heros"
                class="hidden text-laiton-400/30 lg:block"
            />

            <!-- La constellation du dé, dans le ciel à droite. -->
            <ConstellationDuDe
                class="pointer-events-none absolute right-[9%] top-[12%] hidden w-44 text-laiton-300/25 lg:block"
                aria-hidden="true"
            />

            <!-- Les bords du monde : la tour veille à gauche, le serpent
                 des cartes nage à droite, en filigrane sous la lueur. -->
            <TourDeGuet
                class="pointer-events-none absolute bottom-10 left-[5%] hidden w-36 text-laiton-400/[0.16] sm:block"
                aria-hidden="true"
            />
            <SerpentDesCartes
                class="pointer-events-none absolute bottom-8 right-[3%] hidden w-72 text-laiton-400/[0.13] md:block"
                aria-hidden="true"
            />

            <div class="relative w-full max-w-xl">
                <!-- On peut essayer de la souffler : elle résiste souvent,
                     cède parfois, et se rallume toute seule. -->
                <Chandelle
                    eteignable
                    class="mx-auto h-24 w-auto text-laiton-400 motion-safe:animate-apparait"
                    @allumee="bougieAllumee = $event"
                />

                <!-- La page force la nuit : la teinte de nuit est forcée
                     aussi, le `dark:` de .mention ne répondrait pas. -->
                <p
                    class="mention mt-6 text-laiton-400 motion-safe:animate-apparait"
                    style="animation-delay: 80ms; animation-fill-mode: both"
                >
                    Jeu de rôle narratif
                </p>

                <h1
                    class="mt-4 font-serif text-4xl leading-tight tracking-tight motion-safe:animate-apparait sm:text-5xl"
                    style="animation-delay: 140ms; animation-fill-mode: both"
                >
                    Une table, plusieurs maisons
                </h1>

                <p
                    class="mx-auto mt-5 max-w-md text-lg leading-relaxed text-stone-400 motion-safe:animate-apparait"
                    style="animation-delay: 200ms; animation-fill-mode: both"
                >
                    Chacun chez soi, une même partie. Claude, une intelligence
                    artificielle, tient le rôle du maître du jeu : il décrit, il
                    arbitre, il se souvient.
                </p>

                <div
                    class="mt-10 flex flex-wrap items-center justify-center gap-4 motion-safe:animate-apparait"
                    style="animation-delay: 260ms; animation-fill-mode: both"
                >
                    <template v-if="inscriptionOuverte">
                        <!-- Le sceau de laiton, dans sa déclinaison de nuit :
                             la page ignore le thème, les classes dark: n'y
                             répondraient pas. -->
                        <Link
                            :href="route('inscription.ouverte')"
                            class="inline-flex items-center rounded-md border border-laiton-500 bg-gradient-to-b from-laiton-400 to-laiton-500 px-7 py-3 text-base font-semibold text-encre-950 shadow-sm transition hover:from-laiton-300 hover:to-laiton-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 focus-visible:ring-offset-2 focus-visible:ring-offset-encre-950"
                        >
                            Créer un compte
                        </Link>
                        <Link
                            :href="route('login')"
                            class="inline-flex items-center rounded-md border border-laiton-400/40 px-6 py-3 text-base font-medium text-laiton-300 transition hover:border-laiton-400 hover:bg-laiton-400/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 focus-visible:ring-offset-2 focus-visible:ring-offset-encre-950"
                        >
                            Se connecter
                        </Link>
                    </template>
                    <Link
                        v-else
                        :href="route('login')"
                        class="inline-flex items-center rounded-md bg-parchemin-50 px-7 py-3 text-base font-medium text-encre-950 ring-1 ring-laiton-400/40 transition hover:bg-parchemin-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 focus-visible:ring-offset-2 focus-visible:ring-offset-encre-950"
                    >
                        Rejoindre la table
                    </Link>
                </div>

                <p
                    v-if="!inscriptionOuverte"
                    class="mt-8 text-sm text-stone-500"
                >
                    L'inscription se fait uniquement sur invitation. Demandez
                    son lien à l'hôte de votre partie.
                </p>
            </div>
        </section>

        <!-- ==================== Deuxième temps : comment on joue ==================== -->
        <section
            :ref="(el) => el && !temps.includes(el) && temps.push(el)"
            class="entree-en-scene relative border-t border-encre-800 px-6 py-16"
        >
            <!-- L'histoire des marges, premier temps : le voyageur se met
                 en route. La route passe sous ses pas et descend, en
                 zigzag, jusqu'à l'auberge du dernier appel. -->
            <TraceDeRoute
                :trace="ROUTE.voyageur"
                class="hidden text-laiton-400/30 lg:block"
            />
            <VoyageurEnMarche
                class="pointer-events-none absolute bottom-2 left-[4%] hidden w-36 text-laiton-400/[0.15] lg:block"
                aria-hidden="true"
            />
            <BosquetDePins
                class="pointer-events-none absolute bottom-3 right-[16%] hidden w-24 text-laiton-400/[0.13] lg:block"
                aria-hidden="true"
            />
            <div class="mx-auto max-w-3xl text-center">
                <p class="mention text-laiton-400">Comment on joue</p>

                <div class="mt-8 grid gap-4 text-left sm:grid-cols-3">
                    <div
                        v-for="etape in ETAPES"
                        :key="etape.numero"
                        class="rounded-lg border border-encre-700 bg-encre-900 p-5 shadow-feuille-sombre"
                    >
                        <span
                            class="font-serif text-2xl leading-none text-laiton-400"
                            aria-hidden="true"
                        >
                            {{ etape.numero }}
                        </span>
                        <h2 class="mt-2 font-medium text-stone-100">
                            {{ etape.titre }}
                        </h2>
                        <p class="mt-1 text-sm leading-relaxed text-stone-400">
                            {{ etape.texte }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==================== Troisième temps : les deux mondes ==================== -->
        <section
            :ref="(el) => el && !temps.includes(el) && temps.push(el)"
            class="entree-en-scene relative border-t border-encre-800 px-6 py-16"
        >
            <!-- Deuxième temps : la croisée des chemins, deux mondes. -->
            <TraceDeRoute
                :trace="ROUTE.poteau"
                class="hidden text-laiton-400/30 lg:block"
            />
            <PoteauIndicateur
                class="pointer-events-none absolute right-[4%] top-10 hidden w-32 text-laiton-400/[0.15] lg:block"
                aria-hidden="true"
            />
            <BosquetDePins
                class="pointer-events-none absolute bottom-4 left-[10%] hidden w-20 -scale-x-100 text-laiton-400/[0.12] lg:block"
                aria-hidden="true"
            />
            <div class="mx-auto max-w-3xl text-center">
                <p class="mention text-laiton-400">Deux mondes</p>

                <div class="mt-8 grid gap-4 text-left sm:grid-cols-2">
                    <div
                        class="group rounded-lg border border-encre-700 bg-encre-900 p-6 shadow-feuille-sombre transition hover:border-laiton-700"
                    >
                        <EmblemeMonde
                            systeme="terre-du-milieu"
                            class="h-8 w-11 text-laiton-400"
                        />
                        <h2 class="mt-3 font-serif text-lg text-stone-100">
                            La Terre du Milieu
                        </h2>
                        <p class="mt-1 text-sm leading-relaxed text-stone-400">
                            Six d20 posés tels quels, l'Ombre et la Lumière, des
                            héros mortels sur les routes du Tiers Âge.
                        </p>
                    </div>

                    <div
                        class="group rounded-lg border border-encre-700 bg-encre-900 p-6 shadow-feuille-sombre transition hover:border-laiton-700"
                    >
                        <EmblemeMonde
                            systeme="dnd5e"
                            class="h-8 w-8 text-laiton-400 motion-safe:group-hover:animate-roule"
                        />
                        <h2 class="mt-3 font-serif text-lg text-stone-100">
                            Dungeons &amp; Dragons 5e
                        </h2>
                        <p class="mt-1 text-sm leading-relaxed text-stone-400">
                            Le capital de dés à répartir, les classes, et le
                            grand catalogue d'armes et d'objets magiques.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==================== Quatrième temps : le conteur ==================== -->
        <section
            :ref="(el) => el && !temps.includes(el) && temps.push(el)"
            class="entree-en-scene relative border-t border-encre-800 px-6 py-16"
        >
            <!-- Troisième temps : la halte, le feu, le conteur. -->
            <TraceDeRoute
                :trace="ROUTE.feu"
                class="hidden text-laiton-400/30 lg:block"
            />
            <FeuDeCamp
                class="pointer-events-none absolute bottom-10 left-[5%] hidden w-32 text-laiton-400/[0.15] lg:block"
                aria-hidden="true"
            />
            <!-- Trois lucioles autour du feu, au battement lent. -->
            <span
                v-for="(luciole, i) in [
                    { left: '13%', bottom: '11rem', delay: '0s' },
                    { left: '16%', bottom: '8rem', delay: '0.9s' },
                    { left: '10.5%', bottom: '6.5rem', delay: '1.7s' },
                ]"
                :key="i"
                class="pointer-events-none absolute hidden h-1 w-1 rounded-full bg-laiton-300/40 motion-safe:animate-pulse-slow lg:block"
                :style="{
                    left: luciole.left,
                    bottom: luciole.bottom,
                    animationDelay: luciole.delay,
                }"
                aria-hidden="true"
            ></span>
            <div class="mx-auto max-w-3xl text-center">
                <p class="mention text-laiton-400">Le conteur veille</p>

                <div class="mt-8 grid gap-4 text-left sm:grid-cols-2">
                    <div
                        v-for="veille in VEILLES"
                        :key="veille.cle"
                        class="rounded-lg border border-encre-700 bg-encre-900 p-5 shadow-feuille-sombre"
                    >
                        <Logo
                            v-if="veille.cle === 'des'"
                            class="h-6 w-6 text-laiton-400"
                        />
                        <svg
                            v-else-if="veille.cle === 'memoire'"
                            class="h-6 w-6 text-laiton-400"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.4"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path
                                d="M12 6.5C10 5 7 5 4 6.5v12c3-1.5 6-1.5 8 0 2-1.5 5-1.5 8 0v-12c-3-1.5-6-1.5-8 0z"
                            />
                            <path d="M12 6.5v12" />
                        </svg>
                        <svg
                            v-else-if="veille.cle === 'secret'"
                            class="h-6 w-6 text-laiton-400"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.4"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <rect
                                x="3.5"
                                y="5.5"
                                width="17"
                                height="13"
                                rx="1.5"
                            />
                            <path d="M4.5 7.5 12 13l7.5-5.5" />
                            <circle cx="12" cy="13" r="1.6" />
                        </svg>
                        <svg
                            v-else
                            class="h-6 w-6 text-laiton-400"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.4"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path d="M4.5 10v4h3.5l4.5 3.5v-11L8 10z" />
                            <path d="M15.5 9.5c1.4 1.4 1.4 3.6 0 5" />
                            <path d="M18 7.5c2.4 2.4 2.4 6.6 0 9" />
                        </svg>

                        <h2 class="mt-3 font-medium text-stone-100">
                            {{ veille.titre }}
                        </h2>
                        <p class="mt-1 text-sm leading-relaxed text-stone-400">
                            {{ veille.texte }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==================== Cinquième temps : un extrait ==================== -->
        <section
            :ref="(el) => el && !temps.includes(el) && temps.push(el)"
            class="entree-en-scene relative border-t border-encre-800 px-6 py-16"
        >
            <!-- Quatrième temps : ce qui s'est passé s'écrit. -->
            <TraceDeRoute
                :trace="ROUTE.plume"
                class="hidden text-laiton-400/30 lg:block"
            />
            <PlumeEtEncrier
                class="pointer-events-none absolute bottom-8 right-[6%] hidden w-28 text-laiton-400/[0.15] lg:block"
                aria-hidden="true"
            />
            <div class="mx-auto max-w-2xl text-center">
                <p class="mention text-laiton-400">Un tour, tel qu'on le lit</p>

                <div
                    class="mt-8 rounded-lg border border-encre-700 bg-encre-900 px-7 py-8 text-left shadow-feuille-sombre sm:px-10"
                >
                    <p
                        class="lettrine font-serif text-base leading-relaxed text-stone-300 sm:text-lg"
                    >
                        La neige tient aux carreaux, et la salle commune sent la
                        cire chaude et le pain. Près de l'âtre, un voyageur
                        replie une carte, un peu trop vite pour un homme qui
                        n'aurait rien à cacher.
                    </p>
                    <p
                        class="mt-4 font-serif text-base italic leading-relaxed text-stone-300 sm:text-lg"
                    >
                        « On barre la porte à la nuit tombée, dit l'aubergiste
                        sans lever les yeux. Si vous sortez, vous sortez pour de
                        bon. »
                    </p>

                    <!-- Le jeton d'un jet, comme en salle : des chiffres
                         vérifiables entre deux répliques. -->
                    <div class="mt-6 flex justify-center">
                        <p
                            class="jeton relative px-6 py-2.5 text-center text-xs text-stone-400"
                        >
                            <span class="mention text-laiton-400">
                                Elwen · Perception
                            </span>
                            <span class="mt-0.5 block">
                                d20 + 3 =
                                <strong class="text-laiton-300">17</strong>
                                contre 14 : réussite
                            </span>
                        </p>
                    </div>
                </div>

                <p class="mt-4 text-xs text-stone-500">
                    Le récit du conteur, puis les dés, calculés par le serveur
                    et montrés à toute la table.
                </p>
            </div>
        </section>

        <!-- ==================== L'appel final ==================== -->
        <section
            :ref="(el) => el && !temps.includes(el) && temps.push(el)"
            class="entree-en-scene relative border-t border-encre-800 px-6 py-20 text-center"
        >
            <div
                class="pointer-events-none absolute left-1/2 top-1/2 h-64 w-96 -translate-x-1/2 -translate-y-1/2 rounded-full bg-amber-500/10 blur-3xl"
                aria-hidden="true"
            ></div>
            <!-- Dernier temps : le voyage s'achève à l'auberge, fenêtre
                 éclairée et enseigne au d20. La route s'arrête à sa
                 porte. -->
            <TraceDeRoute
                :trace="ROUTE.auberge"
                class="hidden text-laiton-400/30 lg:block"
            />
            <AubergeDuSeuil
                class="pointer-events-none absolute bottom-6 left-[6%] hidden w-44 text-laiton-400/[0.16] lg:block"
                aria-hidden="true"
            />
            <!-- Les dernières pierres du chemin, devant la porte. -->
            <svg
                class="pointer-events-none absolute bottom-7 left-[18%] hidden w-14 text-laiton-400/[0.14] lg:block"
                viewBox="0 0 60 20"
                fill="none"
                stroke="currentColor"
                stroke-width="1.2"
                stroke-linecap="round"
                aria-hidden="true"
            >
                <path
                    d="M4 14c3-4 8-4 11 0M22 16c3-4 8-4 11 0M40 13c3-4 8-4 11 0"
                />
            </svg>
            <div class="relative mx-auto max-w-xl">
                <p class="mention text-laiton-400">La table est dressée</p>
                <h2
                    class="mt-3 font-serif text-3xl leading-tight tracking-tight"
                >
                    Prenez place
                </h2>
                <div class="mt-8 flex justify-center">
                    <Link
                        v-if="inscriptionOuverte"
                        :href="route('inscription.ouverte')"
                        class="inline-flex items-center rounded-md border border-laiton-500 bg-gradient-to-b from-laiton-400 to-laiton-500 px-7 py-3 text-base font-semibold text-encre-950 shadow-sm transition hover:from-laiton-300 hover:to-laiton-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 focus-visible:ring-offset-2 focus-visible:ring-offset-encre-950"
                    >
                        Créer un compte
                    </Link>
                    <Link
                        v-else
                        :href="route('login')"
                        class="inline-flex items-center rounded-md bg-parchemin-50 px-7 py-3 text-base font-medium text-encre-950 ring-1 ring-laiton-400/40 transition hover:bg-parchemin-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 focus-visible:ring-offset-2 focus-visible:ring-offset-encre-950"
                    >
                        Rejoindre la table
                    </Link>
                </div>
            </div>
        </section>

        <!-- ==================== Pied de page ==================== -->
        <footer class="relative border-t border-encre-800 px-6 py-10">
            <div class="mx-auto max-w-3xl">
                <Ornement court />
                <div
                    class="flex flex-wrap items-center justify-between gap-4 text-sm text-stone-500"
                >
                    <span class="inline-flex items-center gap-2">
                        <Logo class="h-4 w-4 text-laiton-500" />
                        Plusieurs joueurs, chacun chez soi, la même histoire.
                    </span>
                    <span class="flex gap-4">
                        <Link
                            :href="route('login')"
                            class="rounded transition hover:text-stone-300"
                        >
                            Se connecter
                        </Link>
                        <Link
                            v-if="inscriptionOuverte"
                            :href="route('inscription.ouverte')"
                            class="rounded transition hover:text-stone-300"
                        >
                            Créer un compte
                        </Link>
                    </span>
                </div>
                <p class="mt-3 text-xs text-stone-600">
                    <Link
                        :href="route('mentions-legales')"
                        class="rounded transition hover:text-stone-400"
                    >
                        Mentions légales
                    </Link>
                    <span class="px-1.5 text-laiton-700" aria-hidden="true"
                        >·</span
                    >
                    <Link
                        :href="route('confidentialite')"
                        class="rounded transition hover:text-stone-400"
                    >
                        Confidentialité
                    </Link>
                    <span class="px-1.5 text-laiton-700" aria-hidden="true"
                        >·</span
                    >
                    <Link
                        :href="route('conditions-generales')"
                        class="rounded transition hover:text-stone-400"
                    >
                        Conditions d'utilisation
                    </Link>
                </p>
            </div>
        </footer>
    </div>
</template>

<style scoped>
/* L'entrée en scène des deuxième et troisième temps : un fondu qui monte,
   déclenché quand le bloc entre dans le champ. La préférence de mouvement
   réduite est gérée au montage, qui rend tout visible d'emblée. */
.entree-en-scene {
    opacity: 0;
    transform: translateY(10px);
    transition:
        opacity 0.7s ease-out,
        transform 0.7s ease-out;
}

.entree-en-scene.est-visible {
    opacity: 1;
    transform: none;
}

@media (prefers-reduced-motion: reduce) {
    .entree-en-scene {
        opacity: 1;
        transform: none;
        transition: none;
    }
}

/* La page force la nuit : la lettrine aussi. Sans cela, elle suivrait le
   thème du visiteur et deviendrait un or éteint sur fond d'encre. */
.entree-en-scene .lettrine::first-letter {
    color: #d8a54e;
}
</style>

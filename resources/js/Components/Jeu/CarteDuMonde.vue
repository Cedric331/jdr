<script setup>
import axios from 'axios';
import { computed, ref, watch } from 'vue';

/**
 * La carte du monde, dessinée par le serveur.
 *
 * Pas une image générée : une carte au trait, dans le style des gravures
 * du jeu, cohérente par construction. Les lieux naissent du journal et de
 * la clôture, les routes pointillées les relient, et la position de
 * chaque personnage s'y voit, parce que la compagnie n'est pas forcément
 * au même endroit.
 *
 * La modale demande la carte au serveur À L'OUVERTURE : elle est à jour
 * sans recharger la salle, et une salle dont personne n'ouvre la carte ne
 * la télécharge jamais.
 */
const props = defineProps({
    partie: { type: String, required: true },
    disponible: { type: Boolean, default: false },
    monPersonnage: { type: String, default: null },
});

const ouvert = ref(false);
const carte = ref(null);
const enChargement = ref(false);

const ouvrir = async () => {
    ouvert.value = true;
    enChargement.value = true;

    try {
        const reponse = await axios.get(route('parties.carte', props.partie));
        carte.value = reponse.data;
    } catch {
        carte.value = null;
    } finally {
        enChargement.value = false;
    }

    zoom.value = 1;
    tx.value = 0;
    ty.value = 0;

    // « Vous êtes ici » : si j'ai un fanion, la carte s'ouvre dessus. On
    // l'ouvre pour se situer, elle doit répondre avant qu'on la cherche.
    meRetrouver();
};

const lieux = computed(() => carte.value?.lieux ?? []);
const parId = computed(
    () => new Map(lieux.value.map((lieu) => [lieu.id, lieu])),
);

/** Les routes, légèrement courbées : une carte à la main n'a pas de règle. */
const routes = computed(() =>
    (carte.value?.liens ?? [])
        .map((lien) => {
            const a = parId.value.get(lien.de);
            const b = parId.value.get(lien.vers);

            if (!a || !b) return null;

            // La flèche de la courbe est déterministe : la même route se
            // dessine pareil à chaque ouverture.
            const mx = (a.x + b.x) / 2;
            const my = (a.y + b.y) / 2;
            const dx = b.x - a.x;
            const dy = b.y - a.y;
            const longueur = Math.hypot(dx, dy) || 1;
            const bombe =
                ((lien.de * 7 + lien.vers * 13) % 2 ? 1 : -1) *
                Math.min(4, longueur * 0.14);

            return {
                cle: `${lien.de}-${lien.vers}`,
                // Parcourue en vrai, ou seulement racontée : le trait change.
                parcourue: lien.parcourue === true,
                d: `M ${a.x} ${a.y} Q ${mx - (dy / longueur) * bombe} ${
                    my + (dx / longueur) * bombe
                } ${b.x} ${b.y}`,
            };
        })
        .filter(Boolean),
);

/** Les quêtes ouvertes, par lieu : servies par le serveur, qui a fait le
    rapprochement exact (le fait `lieu` du journal, pas une fouille). */
const quetesParLieu = computed(() => {
    const parLieu = new Map();

    for (const quete of carte.value?.quetes ?? []) {
        parLieu.set(quete.lieu, [
            ...(parLieu.get(quete.lieu) ?? []),
            quete.titre,
        ]);
    }

    return parLieu;
});

/**
 * De quel côté du point va l'étiquette (true = dessous).
 *
 * Elle FUIT le voisin le plus proche : un lieu dont le voisin est
 * au-dessus écrit son nom en dessous, et réciproquement. À hauteur
 * égale, les voisins en x alternent. Ce n'est pas un placement parfait,
 * c'est celui qui évite les chevauchements qu'on a vus : deux noms longs
 * côte à côte, et deux lieux superposés en diagonale.
 */
const coteEtiquette = computed(() => {
    const parX = [...lieux.value].sort((a, b) => a.x - b.x);
    const rang = new Map(parX.map((lieu, i) => [lieu.id, i]));
    const cote = new Map();

    for (const lieu of lieux.value) {
        let proche = null;
        let meilleure = Infinity;

        for (const autre of lieux.value) {
            if (autre.id === lieu.id || Math.abs(autre.x - lieu.x) > 26) {
                continue;
            }

            const distance =
                Math.abs(autre.x - lieu.x) + Math.abs(autre.y - lieu.y);

            if (distance < meilleure) {
                meilleure = distance;
                proche = autre;
            }
        }

        cote.set(
            lieu.id,
            proche && Math.abs(proche.y - lieu.y) > 2
                ? proche.y < lieu.y
                : rang.get(lieu.id) % 2 === 0,
        );
    }

    return cote;
});

/** Qui est où : les marqueurs par lieu, décalés quand on s'y retrouve. */
const marqueurs = computed(() => {
    const parLieu = new Map();

    for (const position of carte.value?.positions ?? []) {
        const lieu = parId.value.get(position.lieu);

        if (!lieu) continue;

        const rang = parLieu.get(position.lieu)?.length ?? 0;

        const entree = {
            personnage: position.personnage,
            moi: position.personnage === props.monPersonnage,
            x: lieu.x + 1.6 + rang * 2.3,
            y: lieu.y - 2.2,
            lieuNom: lieu.nom,
        };

        parLieu.set(position.lieu, [
            ...(parLieu.get(position.lieu) ?? []),
            entree,
        ]);
    }

    return [...parLieu.values()].flat();
});

/* ----- Zoom et déplacement : la carte se tient en main. ----- */

const zoom = ref(1);
const tx = ref(0);
const ty = ref(0);
const toile = ref(null);

// Le plancher est SOUS 1 depuis le 8 décembre 2026 : on doit pouvoir
// prendre du recul, pas seulement agrandir. En dessous de 1, toute la
// toile tient déjà dans le cadre : le déplacement n'a plus de sens, il se
// remet à zéro dès qu'on repasse ce seuil.
const ZOOM_MIN = 0.5;
const ZOOM_MAX = 5;

const zoomer = (facteur) => {
    zoom.value = Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, zoom.value * facteur));

    if (zoom.value <= 1) {
        tx.value = 0;
        ty.value = 0;
    }
};

const molette = (evenement) => {
    zoomer(evenement.deltaY < 0 ? 1.18 : 1 / 1.18);
};

/** Du pixel à l'unité de la toile : le glissement doit suivre le doigt. */
const unitesParPixel = () => {
    const boite = toile.value?.getBoundingClientRect();

    return boite ? 100 / boite.width : 0.2;
};

let glisse = null;

const prendre = (evenement) => {
    // Saisir la carte referme l'infobulle : au doigt, c'est le seul geste
    // qui dise « j'ai fini de lire ».
    bulle.value = null;
    glisse = { x: evenement.clientX, y: evenement.clientY };
    evenement.currentTarget.setPointerCapture?.(evenement.pointerId);
};

const trainer = (evenement) => {
    if (!glisse) return;

    const rapport = unitesParPixel() / zoom.value;

    tx.value += (evenement.clientX - glisse.x) * rapport;
    ty.value += (evenement.clientY - glisse.y) * rapport;
    glisse = { x: evenement.clientX, y: evenement.clientY };
};

const lacher = () => {
    glisse = null;
};

/** Le zoom s'ancre au centre de la toile, pas à son coin. */
const transformation = computed(
    () =>
        `translate(50 37.5) scale(${zoom.value}) translate(${
            tx.value - 50
        } ${ty.value - 37.5})`,
);

/* ----- Chaque lieu raconte : l'infobulle au survol. ----- */

/**
 * Ce qu'un lieu a à dire : le début de son entrée de journal, ses faits
 * datés, les quêtes ouvertes qui le nomment. Rien de tout cela ne coûte
 * un token, tout dort déjà en base. Un lieu qui n'a rien à dire ne porte
 * AUCUNE infobulle : mieux vaut rien qu'une bulle vide.
 */
const contenuDuLieu = (lieu) => {
    const quetes = quetesParLieu.value.get(lieu.id) ?? [];

    if (!lieu.description && !lieu.faits?.length && !quetes.length) {
        return null;
    }

    return {
        titre: lieu.nom,
        description: lieu.description ?? null,
        faits: lieu.faits ?? [],
        quetes,
    };
};

/**
 * L'infobulle, téléportée dans le body et positionnée en fixed, comme
 * celles de la fiche : le panneau de la modale rognerait une bulle
 * simplement absolute. Ouverte au survol, au clavier et au doigt.
 */
const bulle = ref(null);

const montrerLeLieu = (evenement, lieu) => {
    const contenu = contenuDuLieu(lieu);

    if (contenu === null) return;

    const boite = evenement.currentTarget.getBoundingClientRect();

    bulle.value = {
        ...contenu,
        x: boite.left + boite.width / 2,
        y: boite.top - 6,
    };
};

const cacherLeLieu = () => {
    bulle.value = null;
};

// Fermer la carte sans quitter le point du doigt laisserait l'infobulle
// orpheline à l'écran : elle vit dans le body, pas dans la modale.
watch(ouvert, () => {
    bulle.value = null;
});

/* ----- « Vous êtes ici » : la carte répond d'abord à cette question. ----- */

const monFanion = computed(() => marqueurs.value.find((m) => m.moi) ?? null);

/**
 * Centre la toile sur mon fanion, à un zoom de lecture. On ouvre la carte
 * pour se situer : elle doit répondre avant qu'on la fasse défiler. Le
 * centrage est un simple décalage : au facteur près, un point (px, py)
 * passe au centre quand tx = 50 − px et ty = 37,5 − py.
 */
const meRetrouver = () => {
    if (!monFanion.value) return;

    zoom.value = Math.max(zoom.value, 1.8);
    tx.value = 50 - monFanion.value.x;
    ty.value = 37.5 - monFanion.value.y;
};
</script>

<template>
    <button
        v-if="disponible"
        type="button"
        class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
        title="La carte du monde, dressée au fil de l'exploration"
        @click="ouvrir"
    >
        Carte
    </button>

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
                aria-label="La carte du monde"
                @keydown.esc="ouvert = false"
            >
                <div
                    class="absolute inset-0 bg-encre-950/70 backdrop-blur-[2px]"
                    @click="ouvert = false"
                ></div>

                <div
                    class="feuille grain-papier relative flex max-h-[88vh] w-full max-w-3xl flex-col p-5"
                >
                    <span
                        class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-transparent via-laiton-400 to-transparent"
                        aria-hidden="true"
                    ></span>

                    <div class="flex items-baseline justify-between gap-3">
                        <div>
                            <h2 class="titre-ouvrage text-xl">
                                La carte du monde
                            </h2>
                            <p
                                class="mt-0.5 text-xs text-stone-500 dark:text-stone-400"
                            >
                                Dressée au fil de l'exploration : elle ne porte
                                que ce que la compagnie sait.
                            </p>
                        </div>

                        <button
                            type="button"
                            class="rounded p-1 text-stone-400 transition hover:text-stone-800 dark:text-stone-500 dark:hover:text-stone-200"
                            aria-label="Fermer la carte"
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
                    </div>

                    <p
                        v-if="enChargement"
                        class="py-16 text-center text-sm italic text-stone-500"
                    >
                        Le cartographe déroule son parchemin…
                    </p>

                    <template v-else-if="carte && lieux.length">
                        <div
                            class="dark:border-encre-600 relative mt-3 min-h-0 overflow-hidden rounded border border-parchemin-300 bg-parchemin-100/50 dark:bg-encre-900/40"
                        >
                            <svg
                                ref="toile"
                                viewBox="0 0 100 75"
                                class="block w-full cursor-grab touch-none select-none text-stone-700 active:cursor-grabbing dark:text-stone-300"
                                role="img"
                                aria-label="Les lieux découverts, les routes connues et la position des personnages"
                                @wheel.prevent="molette"
                                @pointerdown="prendre"
                                @pointermove="trainer"
                                @pointerup="lacher"
                                @pointercancel="lacher"
                            >
                                <g :transform="transformation">
                                    <!-- Les routes : en pointillés quand elles
                                         sont seulement racontées, en trait
                                         plein quand la compagnie les a
                                         PARCOURUES. Le voyage se lit sur la
                                         carte sans une légende. -->
                                    <path
                                        v-for="route_ in routes"
                                        :key="route_.cle"
                                        :d="route_.d"
                                        :data-parcourue="
                                            route_.parcourue ? 'oui' : 'non'
                                        "
                                        fill="none"
                                        :stroke-width="
                                            route_.parcourue ? 1.3 : 1.6
                                        "
                                        :stroke-dasharray="
                                            route_.parcourue ? null : '0.01 6'
                                        "
                                        stroke-linecap="round"
                                        vector-effect="non-scaling-stroke"
                                        class="stroke-current text-laiton-600 dark:text-laiton-400"
                                        :class="
                                            route_.parcourue
                                                ? 'opacity-60'
                                                : 'opacity-80'
                                        "
                                    />

                                    <!-- Un lieu FOULÉ se dessine en plein ; un
                                         lieu connu par ouï-dire reste plus
                                         pâle, en contour tireté : la carte dit
                                         d'elle-même ce qui reste à explorer.
                                         Et chaque lieu qui a quelque chose à
                                         raconter (journal, faits, quêtes) le
                                         dit au survol, au clavier et au
                                         doigt. -->
                                    <g
                                        v-for="lieu in lieux"
                                        :key="lieu.id"
                                        :data-lieu="lieu.nom"
                                        :data-visite="
                                            lieu.visite ? 'oui' : 'non'
                                        "
                                        :class="[
                                            lieu.visite ? '' : 'opacity-60',
                                            contenuDuLieu(lieu)
                                                ? 'cursor-help'
                                                : '',
                                        ]"
                                        :tabindex="
                                            contenuDuLieu(lieu) ? 0 : null
                                        "
                                        :role="
                                            contenuDuLieu(lieu) ? 'img' : null
                                        "
                                        :aria-label="
                                            contenuDuLieu(lieu)
                                                ? `${lieu.nom} : ${[
                                                      lieu.description,
                                                      ...(lieu.faits ?? []),
                                                  ]
                                                      .filter(Boolean)
                                                      .join(' ')}`
                                                : null
                                        "
                                        class="focus:outline-none"
                                        @mouseenter="
                                            montrerLeLieu($event, lieu)
                                        "
                                        @mouseleave="cacherLeLieu"
                                        @focus="montrerLeLieu($event, lieu)"
                                        @blur="cacherLeLieu"
                                        @click.stop="
                                            montrerLeLieu($event, lieu)
                                        "
                                    >
                                        <circle
                                            :cx="lieu.x"
                                            :cy="lieu.y"
                                            :r="1.1 / zoom"
                                            class="fill-current text-laiton-600 dark:text-laiton-400"
                                        />
                                        <circle
                                            :cx="lieu.x"
                                            :cy="lieu.y"
                                            :r="2 / zoom"
                                            fill="none"
                                            stroke-width="1"
                                            :stroke-dasharray="
                                                lieu.visite ? null : '3 3'
                                            "
                                            vector-effect="non-scaling-stroke"
                                            class="stroke-current text-laiton-600 opacity-50 dark:text-laiton-400"
                                        />
                                        <text
                                            :x="lieu.x"
                                            :y="
                                                lieu.y +
                                                (coteEtiquette.get(lieu.id)
                                                    ? 4.6
                                                    : -3.6) /
                                                    zoom
                                            "
                                            text-anchor="middle"
                                            :font-size="2.7 / zoom"
                                            class="fill-current"
                                            style="
                                                font-family: inherit;
                                                letter-spacing: 0.04em;
                                            "
                                        >
                                            {{ lieu.nom }}
                                        </text>

                                        <!-- Le point d'information : quelque
                                             chose de notable s'est su ici. En
                                             cire, la couleur de ce qui
                                             marque. -->
                                        <circle
                                            v-if="lieu.faits?.length"
                                            :cx="lieu.x + 2.4 / zoom"
                                            :cy="lieu.y - 2.4 / zoom"
                                            :r="1 / zoom"
                                            class="fill-current text-cire-500 dark:text-cire-400"
                                            data-point="fait"
                                        />

                                        <!-- La quête ouverte qui nomme ce
                                             lieu : un losange de laiton, le
                                             sceau des affaires en cours. -->
                                        <path
                                            v-if="quetesParLieu.get(lieu.id)"
                                            :d="`M ${lieu.x - 2.4 / zoom} ${
                                                lieu.y - 3.3 / zoom
                                            } l ${0.9 / zoom} ${0.9 / zoom} l ${
                                                -0.9 / zoom
                                            } ${0.9 / zoom} l ${-0.9 / zoom} ${
                                                -0.9 / zoom
                                            } Z`"
                                            class="fill-current text-laiton-500 dark:text-laiton-300"
                                            data-point="quete"
                                        />
                                    </g>

                                    <!-- Qui est où : un fanion par personnage. -->
                                    <g
                                        v-for="marqueur in marqueurs"
                                        :key="marqueur.personnage"
                                    >
                                        <path
                                            :d="`M ${marqueur.x} ${marqueur.y} l ${
                                                1.8 / zoom
                                            } ${0.9 / zoom} l ${-1.8 / zoom} ${
                                                0.9 / zoom
                                            } Z`"
                                            :class="
                                                marqueur.moi
                                                    ? 'fill-current text-cire-600 dark:text-cire-400'
                                                    : 'fill-current text-stone-500 dark:text-stone-400'
                                            "
                                        />
                                        <line
                                            :x1="marqueur.x"
                                            :y1="marqueur.y"
                                            :x2="marqueur.x"
                                            :y2="marqueur.y + 2.6 / zoom"
                                            stroke-width="1"
                                            vector-effect="non-scaling-stroke"
                                            class="stroke-current text-stone-500 dark:text-stone-400"
                                        />
                                    </g>
                                </g>

                                <!-- La rose des vents, hors du zoom : un
                                     repère de cadre, pas un lieu. -->
                                <g
                                    transform="translate(93.5 68)"
                                    class="text-laiton-500 opacity-70"
                                    aria-hidden="true"
                                >
                                    <path
                                        d="M0 -4.2 L1 0 L0 4.2 L-1 0 Z M-4.2 0 L0 -1 L4.2 0 L0 1 Z"
                                        fill="currentColor"
                                    />
                                    <text
                                        y="-5.4"
                                        text-anchor="middle"
                                        font-size="2.4"
                                        class="fill-current"
                                    >
                                        N
                                    </text>
                                </g>
                            </svg>

                            <!-- Le zoom au doigt comme au clic. -->
                            <div
                                class="absolute right-2 top-2 flex flex-col gap-1"
                            >
                                <button
                                    type="button"
                                    class="dark:border-encre-600 h-7 w-7 rounded border border-parchemin-300 bg-parchemin-50/90 text-sm font-semibold text-stone-700 transition hover:border-laiton-400 dark:bg-encre-900/90 dark:text-stone-200"
                                    aria-label="Agrandir la carte"
                                    @click="zoomer(1.4)"
                                >
                                    +
                                </button>
                                <button
                                    type="button"
                                    class="dark:border-encre-600 h-7 w-7 rounded border border-parchemin-300 bg-parchemin-50/90 text-sm font-semibold text-stone-700 transition hover:border-laiton-400 dark:bg-encre-900/90 dark:text-stone-200"
                                    aria-label="Réduire la carte"
                                    @click="zoomer(1 / 1.4)"
                                >
                                    −
                                </button>
                                <!-- « Vous êtes ici » : revenir à son fanion
                                     d'un geste, après avoir exploré la
                                     toile. -->
                                <button
                                    v-if="monFanion"
                                    type="button"
                                    class="dark:border-encre-600 flex h-7 w-7 items-center justify-center rounded border border-parchemin-300 bg-parchemin-50/90 text-cire-600 transition hover:border-laiton-400 dark:bg-encre-900/90 dark:text-cire-400"
                                    aria-label="Me retrouver sur la carte"
                                    title="Me retrouver"
                                    @click="meRetrouver"
                                >
                                    <span aria-hidden="true">⚑</span>
                                </button>
                            </div>
                        </div>

                        <!-- La légende dit les noms en entier : un fanion se
                             repère, il ne se lit pas. -->
                        <p
                            v-if="marqueurs.length"
                            class="mt-2 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-stone-500 dark:text-stone-400"
                        >
                            <span
                                v-for="marqueur in marqueurs"
                                :key="`legende-${marqueur.personnage}`"
                            >
                                <span
                                    :class="
                                        marqueur.moi
                                            ? 'text-cire-600 dark:text-cire-400'
                                            : ''
                                    "
                                    aria-hidden="true"
                                    >⚑</span
                                >
                                {{ marqueur.personnage }} —
                                {{ marqueur.lieuNom }}
                            </span>
                        </p>

                        <!-- Les lieux dont on a seulement entendu parler :
                             pas de point sur la toile, entendre nommer une
                             ville ne dit pas où elle est. La marge le dit,
                             et c'est une invitation à y aller. -->
                        <p
                            v-if="carte?.evoques?.length"
                            class="mt-1 text-xs italic text-stone-500 dark:text-stone-400"
                        >
                            <span class="mention not-italic">
                                Entendus en chemin
                            </span>
                            {{ carte.evoques.join(' · ') }}
                            — nul ne sait encore où.
                        </p>
                    </template>

                    <p
                        v-else
                        class="py-16 text-center text-sm italic text-stone-500"
                    >
                        Le monde ne s'est pas encore laissé dessiner : explorez,
                        et la carte se remplira.
                    </p>
                </div>
            </div>
        </Transition>
    </Teleport>

    <!-- L'infobulle d'un lieu, hors de la modale : téléportée dans le body
         et positionnée en fixed, sinon le panneau la rognerait au bord.
         Elle cite le journal, les faits datés et les quêtes ouvertes :
         tout dort déjà en base, rien ne coûte un token. -->
    <Teleport to="body">
        <div
            v-if="bulle"
            class="police-panneau pointer-events-none fixed z-[60] max-w-[18rem] -translate-x-1/2 -translate-y-full rounded border border-parchemin-300 bg-parchemin-50 px-2.5 py-1.5 text-xs shadow-feuille dark:border-encre-700 dark:bg-encre-800 dark:shadow-feuille-sombre"
            :style="{
                left: `${bulle.x}px`,
                top: `${bulle.y}px`,
            }"
            role="tooltip"
        >
            <p class="mention">{{ bulle.titre }}</p>
            <p
                v-if="bulle.description"
                class="mt-0.5 italic text-stone-600 dark:text-stone-400"
            >
                {{ bulle.description }}
            </p>
            <p
                v-for="(texte, i) in bulle.faits"
                :key="i"
                class="mt-0.5 text-stone-700 dark:text-stone-300"
            >
                {{ texte }}
            </p>
            <p
                v-for="titre in bulle.quetes"
                :key="`quete-${titre}`"
                class="mt-0.5 text-laiton-600 dark:text-laiton-400"
            >
                ◆ {{ titre }}
            </p>
        </div>
    </Teleport>
</template>

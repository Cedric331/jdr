<script setup>
import { computed } from 'vue';

/**
 * Le plan tactique, pendant un combat.
 *
 * Il est DESSINÉ par le navigateur à partir des cases que le MJ déclare,
 * et non pas illustré par un modèle d'images : une image par round se
 * paierait, mettrait dix secondes à venir, et surtout on ne pourrait rien
 * y mesurer. Ici une case vaut une distance connue, donc le plan répond à
 * la seule question qu'on se pose en combat : est-ce que je peux
 * l'atteindre, et qui peut m'atteindre ?
 *
 * Les distances sont calculées ICI et non sur le serveur, parce qu'elles
 * dépendent de QUI regarde : « à 9 m de toi » n'a de sens que pour un
 * joueur. Le serveur, lui, tient les positions, qui sont les mêmes pour
 * tout le monde.
 */
const props = defineProps({
    combat: { type: Object, default: null },

    /** Le personnage de celui qui regarde, pour mesurer depuis lui. */
    monPersonnage: { type: String, default: null },
});

const plan = computed(() => props.combat?.plan ?? null);
const positions = computed(() => props.combat?.positions ?? []);

const COLONNES = 'ABCDEFGHIJKLMNOPQRST';

/** « B2 » devient { colonne: 1, ligne: 1 }, en partant de zéro. */
const enCoordonnees = (nom) => {
    const colonne = COLONNES.indexOf(String(nom ?? '')[0]);
    const ligne = Number(String(nom ?? '').slice(1)) - 1;

    return colonne < 0 || Number.isNaN(ligne) ? null : { colonne, ligne };
};

/**
 * Le décor, rangé par case pour être peint d'un coup d'œil.
 *
 * Une case ne porte qu'un seul type : si le MJ superpose de l'eau et un
 * mur, le dernier déclaré gagne, et c'est sans conséquence puisque le
 * détail vit dans sa narration.
 */
const terrain = computed(() => {
    const cases = {};

    for (const zone of plan.value?.decor ?? []) {
        for (const nom of zone.cases ?? []) {
            cases[nom] = zone.type;
        }
    }

    return cases;
});

/** Les zones déclarées, pour dire ce que les couleurs veulent dire. */
const zones = computed(() => {
    const vues = new Map();

    for (const zone of plan.value?.decor ?? []) {
        const cle = zone.type + (zone.nom ?? '');

        if (!vues.has(cle)) {
            vues.set(cle, { type: zone.type, nom: zone.nom ?? null });
        }
    }

    return [...vues.values()];
});

const LIBELLES_TERRAIN = {
    mur: 'infranchissable',
    eau: 'eau',
    difficile: 'terrain difficile',
    couvert: 'à couvert',
};

const TEINTES = {
    mur: 'fill-stone-500 dark:fill-stone-600',
    eau: 'fill-sky-300/70 dark:fill-sky-800/70',
    difficile: 'fill-amber-200/70 dark:fill-amber-900/50',
    couvert: 'fill-emerald-200/60 dark:fill-emerald-900/50',
};

/** Les pions, avec leur case résolue et leur initiale. */
const pions = computed(() =>
    positions.value
        .map((p) => ({ ...p, xy: enCoordonnees(p.case) }))
        .filter((p) => p.xy !== null),
);

const moi = computed(
    () => pions.value.find((p) => p.nom === props.monPersonnage)?.xy ?? null,
);

/**
 * La distance en mètres entre deux cases.
 *
 * Mesure de D&D : une diagonale compte comme une case, donc la distance
 * est le plus grand des deux écarts. C'est la règle du document, pas une
 * approximation de notre part.
 */
const distance = (xy) => {
    if (!moi.value || !xy) return null;

    const cases = Math.max(
        Math.abs(xy.colonne - moi.value.colonne),
        Math.abs(xy.ligne - moi.value.ligne),
    );

    return Math.round(cases * (plan.value?.echelle_m ?? 1.5) * 10) / 10;
};

/** Les PV connus d'un adversaire, pour les poser à côté de son pion. */
const adversaire = (nom) =>
    (props.combat?.adversaires ?? []).find((a) => a.nom === nom) ?? null;

const legende = computed(() =>
    pions.value
        .filter((p) => p.nom !== props.monPersonnage)
        .map((p) => ({
            ...p,
            metres: distance(p.xy),
            fiche: adversaire(p.nom),
        }))
        .sort((a, b) => (a.metres ?? 999) - (b.metres ?? 999)),
);

// Le dessin est en unités de case : le SVG s'étire ensuite à la largeur
// qu'on lui donne, donc la grille reste nette à toutes les tailles.
const CASE = 10;

const largeur = computed(() => (plan.value?.largeur ?? 0) * CASE);
const hauteur = computed(() => (plan.value?.hauteur ?? 0) * CASE);

const colonnes = computed(() =>
    [...Array(plan.value?.largeur ?? 0)].map((_, i) => COLONNES[i]),
);
const lignes = computed(() =>
    [...Array(plan.value?.hauteur ?? 0)].map((_, i) => i + 1),
);

/**
 * Deux caractères pour reconnaître un pion sur une case de dix.
 *
 * Le numéro passe AVANT les lettres : « Zombie 1 » et « Zombie 2 »
 * donnaient tous deux « ZO », et deux pions identiques sur un plan
 * tactique valent mieux pas de plan du tout.
 */
const initiales = (nom) => {
    const texte = String(nom ?? '').trim();
    const numero = texte.match(/(\d{1,2})\s*$/);

    if (numero) {
        return (texte[0] + numero[1]).toUpperCase();
    }

    const mots = texte.split(/\s+/).filter(Boolean);

    return (
        mots.length > 1 ? mots[0][0] + mots[1][0] : texte.slice(0, 2)
    ).toUpperCase();
};
</script>

<template>
    <section
        v-if="plan"
        class="feuille police-panneau p-3"
        aria-label="Plan du combat"
    >
        <h3 class="mention flex items-baseline justify-between gap-2">
            <span>Le terrain</span>
            <span class="text-stone-400 dark:text-stone-500">
                1 case = {{ plan.echelle_m }} m
            </span>
        </h3>

        <svg
            class="mt-2 w-full"
            :viewBox="`-4 -4 ${largeur + 5} ${hauteur + 5}`"
            role="img"
            aria-label="Grille tactique du combat"
        >
            <!-- Les repères de colonnes et de lignes : sans eux, impossible
                 de dire « je vais en C3 » au maître du jeu. -->
            <text
                v-for="(lettre, i) in colonnes"
                :key="`c${lettre}`"
                :x="i * CASE + CASE / 2"
                y="-1"
                text-anchor="middle"
                class="fill-stone-400 text-[3px] dark:fill-stone-500"
            >
                {{ lettre }}
            </text>
            <text
                v-for="(numero, i) in lignes"
                :key="`l${numero}`"
                x="-1.5"
                :y="i * CASE + CASE / 2 + 1"
                text-anchor="middle"
                class="fill-stone-400 text-[3px] dark:fill-stone-500"
            >
                {{ numero }}
            </text>

            <!-- Le décor d'abord : les pions se posent dessus. -->
            <template v-for="(lettre, c) in colonnes">
                <rect
                    v-for="(numero, l) in lignes"
                    :key="`${lettre}${numero}`"
                    :x="c * CASE"
                    :y="l * CASE"
                    :width="CASE"
                    :height="CASE"
                    class="stroke-stone-400/60 dark:stroke-stone-500/40"
                    :class="
                        TEINTES[terrain[`${lettre}${numero}`]] ??
                        'fill-transparent'
                    "
                    stroke-width="0.25"
                />
            </template>

            <!-- Les pions. Celui qu'on incarne porte un anneau : en plein
                 combat, on doit se trouver sans lire les étiquettes. -->
            <g v-for="pion in pions" :key="pion.nom">
                <circle
                    :cx="pion.xy.colonne * CASE + CASE / 2"
                    :cy="pion.xy.ligne * CASE + CASE / 2"
                    :r="CASE * 0.36"
                    :class="
                        pion.camp === 'ennemi'
                            ? 'fill-cire-600 dark:fill-cire-500'
                            : 'fill-emerald-700 dark:fill-emerald-600'
                    "
                />
                <circle
                    v-if="pion.nom === monPersonnage"
                    :cx="pion.xy.colonne * CASE + CASE / 2"
                    :cy="pion.xy.ligne * CASE + CASE / 2"
                    :r="CASE * 0.46"
                    fill="none"
                    class="stroke-laiton-500"
                    stroke-width="0.6"
                />
                <text
                    :x="pion.xy.colonne * CASE + CASE / 2"
                    :y="pion.xy.ligne * CASE + CASE / 2 + 1.3"
                    text-anchor="middle"
                    class="fill-white text-[3.4px] font-semibold"
                >
                    {{ initiales(pion.nom) }}
                </text>
            </g>
        </svg>

        <!-- Ce que les couleurs veulent dire. Une case ocre sans un mot
             pour la nommer n'apprend rien à personne. -->
        <ul
            v-if="zones.length"
            class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-stone-500 dark:text-stone-400"
        >
            <li
                v-for="(zone, i) in zones"
                :key="i"
                class="flex items-center gap-1"
            >
                <svg class="h-2.5 w-2.5 shrink-0" viewBox="0 0 10 10">
                    <rect
                        width="10"
                        height="10"
                        :class="TEINTES[zone.type]"
                        class="stroke-stone-400/60"
                        stroke-width="0.8"
                    />
                </svg>
                {{ zone.nom ?? LIBELLES_TERRAIN[zone.type] ?? zone.type }}
            </li>
        </ul>

        <!-- La légende répond à la question qu'on se pose vraiment : qui
             est à portée, et de combien. -->
        <ul class="mt-2 space-y-1 text-xs">
            <li
                v-if="moi"
                class="flex items-baseline justify-between gap-2 text-stone-500 dark:text-stone-400"
            >
                <span>
                    <span class="mr-1 text-laiton-500">◎</span>
                    {{ monPersonnage }}
                </span>
                <span class="tabular-nums">
                    {{ pions.find((p) => p.nom === monPersonnage)?.case }}
                </span>
            </li>

            <li
                v-for="p in legende"
                :key="p.nom"
                class="flex items-baseline justify-between gap-2"
            >
                <span class="min-w-0 truncate">
                    <span
                        class="mr-1"
                        :class="
                            p.camp === 'ennemi'
                                ? 'text-cire-600 dark:text-cire-400'
                                : 'text-emerald-700 dark:text-emerald-400'
                        "
                        >●</span
                    >
                    <span class="text-stone-700 dark:text-stone-300">
                        {{ p.nom }}
                    </span>
                    <span
                        v-if="p.fiche?.pv_max"
                        class="ml-1 tabular-nums text-stone-400 dark:text-stone-500"
                    >
                        {{ p.fiche.pv }}/{{ p.fiche.pv_max }}
                    </span>
                </span>
                <span
                    class="shrink-0 tabular-nums text-stone-500 dark:text-stone-400"
                >
                    {{ p.case
                    }}<template v-if="p.metres !== null">
                        · {{ p.metres }} m</template
                    >
                </span>
            </li>
        </ul>

        <p
            v-if="!moi && pions.length"
            class="mt-2 text-[11px] leading-snug text-stone-400 dark:text-stone-500"
        >
            Votre personnage n'est pas placé sur le plan : les distances
            s'afficheront dès que le maître du jeu l'y posera.
        </p>
    </section>
</template>

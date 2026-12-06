<script setup>
import { computed } from 'vue';

/**
 * Le croquis de mêlée : qui frappe qui, d'un coup d'œil.
 *
 * Il ne demande pas un token de plus au MJ : tout est déjà déclaré à la
 * clôture (`au_contact_de`), le serveur le tient, et le croquis ne fait
 * que le dessiner. C'est aussi le seul dessin du combat pour les modèles
 * en clôture allégée, qui n'envoient pas de plan tactique.
 *
 * Deux lignes de bataille qui se font face : la compagnie à gauche, les
 * adversaires à droite, un trait pointillé par engagement. Les traits qui
 * me visent prennent la cire : c'est la question qu'on se pose en premier.
 */
const props = defineProps({
    adversaires: { type: Array, default: () => [] },
    monPersonnage: { type: String, default: null },
});

const aTerre = (a) => a.pv != null && a.pv <= 0;

/**
 * Le MJ écrit un nom, parfois deux (« Aldric et Brenna ») : on découpe
 * sans rien inventer, et un libellé vide ne fait pas de cible.
 */
const ciblesDe = (adversaire) =>
    String(adversaire.au_contact_de ?? '')
        .split(/\s+et\s+|,/)
        .map((n) => n.trim())
        .filter(Boolean);

const engagements = computed(() =>
    props.adversaires
        .filter((a) => !aTerre(a))
        .flatMap((a) => ciblesDe(a).map((cible) => ({ de: a.nom, vers: cible }))),
);

/** Ma ligne d'abord : c'est moi que je cherche sur un croquis. */
const cibles = computed(() => {
    const noms = [...new Set(engagements.value.map((e) => e.vers))];

    return noms.sort((a, b) =>
        (b === props.monPersonnage) - (a === props.monPersonnage),
    );
});

/**
 * Les assaillants, rangés par la position de leur cible : les traits se
 * croisent moins, et un croquis qui se croise ne se lit plus.
 */
const assaillants = computed(() => {
    const parCible = new Map(cibles.value.map((n, i) => [n, i]));
    const noms = [...new Set(engagements.value.map((e) => e.de))];

    return noms.sort(
        (a, b) =>
            Math.min(...versDe(a).map((v) => parCible.get(v) ?? 99)) -
            Math.min(...versDe(b).map((v) => parCible.get(v) ?? 99)),
    );
});

const versDe = (nom) =>
    engagements.value.filter((e) => e.de === nom).map((e) => e.vers);

/* ----- Géométrie. Tout en unités du viewBox, servies en largeur fluide. ----- */

const PAS = 26;
const HAUT = 14;
const LARGEUR = 240;

const hauteur = computed(
    () =>
        HAUT +
        PAS * Math.max(cibles.value.length, assaillants.value.length, 1) +
        2,
);

const yCible = (nom) => HAUT + cibles.value.indexOf(nom) * PAS + PAS / 2;
const yAssaillant = (nom) =>
    HAUT + assaillants.value.indexOf(nom) * PAS + PAS / 2;

/** Un trait par engagement, légèrement courbé, pointillé comme les routes. */
const traits = computed(() =>
    engagements.value
        .filter((e) => cibles.value.includes(e.vers))
        .map((e) => {
            const y1 = yAssaillant(e.de);
            const y2 = yCible(e.vers);

            return {
                cle: `${e.de}->${e.vers}`,
                surMoi: e.vers === props.monPersonnage,
                d: `M 158 ${y1} C 130 ${y1}, 110 ${y2}, 86 ${y2}`,
            };
        }),
);

/** Un nom long déborde du croquis : on coupe, le titre porte l'entier. */
const court = (nom) => (nom.length > 14 ? nom.slice(0, 13) + '…' : nom);

/** Ceux qui rôdent sans engager : dits en mots, pas dessinés dans le vide. */
const enRetrait = computed(() =>
    props.adversaires
        .filter((a) => !aTerre(a) && ciblesDe(a).length === 0)
        .map((a) => a.nom),
);
</script>

<template>
    <figure v-if="engagements.length" class="m-0">
        <svg
            class="block w-full text-stone-600 dark:text-stone-400"
            :viewBox="`0 0 ${LARGEUR} ${hauteur}`"
            role="img"
            aria-label="Croquis de la mêlée : qui est au contact de qui"
        >
            <!-- Les deux lignes de bataille. -->
            <text
                x="8"
                y="8"
                class="fill-current text-[8px] uppercase tracking-wider opacity-60"
            >
                Compagnie
            </text>
            <text
                x="232"
                y="8"
                text-anchor="end"
                class="fill-current text-[8px] uppercase tracking-wider opacity-60"
            >
                Adversaires
            </text>

            <path
                v-for="trait in traits"
                :key="trait.cle"
                :d="trait.d"
                fill="none"
                stroke-width="1.3"
                stroke-dasharray="2 3"
                stroke-linecap="round"
                class="stroke-current"
                :class="
                    trait.surMoi
                        ? 'text-cire-600 dark:text-cire-400'
                        : 'opacity-50'
                "
            />

            <!-- La compagnie : des cercles, le mien plein. -->
            <g v-for="nom in cibles" :key="`c-${nom}`">
                <circle
                    cx="80"
                    :cy="yCible(nom)"
                    r="3.4"
                    stroke-width="1.2"
                    class="stroke-current"
                    :class="
                        nom === monPersonnage
                            ? 'fill-current text-laiton-600 dark:text-laiton-400'
                            : 'fill-none'
                    "
                />
                <text
                    x="70"
                    :y="yCible(nom) + 3"
                    text-anchor="end"
                    class="fill-current text-[9.5px]"
                    :class="
                        nom === monPersonnage
                            ? 'font-semibold'
                            : 'opacity-80'
                    "
                >
                    <title>{{ nom }}</title>
                    {{ court(nom) }}
                </text>
            </g>

            <!-- Les adversaires : des losanges, l'autre camp à la forme. -->
            <g v-for="nom in assaillants" :key="`a-${nom}`">
                <rect
                    x="160.6"
                    :y="yAssaillant(nom) - 3.4"
                    width="6.8"
                    height="6.8"
                    stroke-width="1.2"
                    class="fill-none stroke-current"
                    :transform="`rotate(45 164 ${yAssaillant(nom)})`"
                />
                <text
                    x="174"
                    :y="yAssaillant(nom) + 3"
                    class="fill-current text-[9.5px] opacity-80"
                >
                    <title>{{ nom }}</title>
                    {{ court(nom) }}
                </text>
            </g>
        </svg>

        <figcaption
            v-if="enRetrait.length"
            class="texte-fiche mt-1 text-stone-400 dark:text-stone-500"
        >
            En retrait : {{ enRetrait.join(', ') }}.
        </figcaption>
    </figure>
</template>

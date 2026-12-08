<script setup>
import { computed } from 'vue';

/**
 * Ce que le serveur tient à la place du MJ.
 *
 * Deux choses se perdaient dans la prose : l'état d'un combat et la date du
 * jour. Le MJ les réécrivait à chaque tour, parfois différemment, et la
 * table n'avait aucun moyen de trancher. Ici elles sont affichées une fois,
 * au-dessus du fil, et elles se remplacent au lieu de s'empiler.
 *
 * Le bandeau disparaît entièrement quand il n'y a rien à dire : hors
 * combat et sans date posée, il n'occupe pas une ligne.
 */
const props = defineProps({
    combat: { type: Object, default: null },
    temps: { type: Object, default: null },

    /**
     * La colonne de combat est-elle dépliée ?
     *
     * Elle dit les mêmes choses, en mieux et à hauteur d'œil. Les répéter
     * ici prendrait trois lignes au-dessus du récit pour rien, et deux
     * listes d'ennemis côte à côte invitent à chercher laquelle est à
     * jour. Le bandeau reste complet partout où la colonne n'existe pas :
     * sous 1280 px, et quand elle est repliée.
     */
    colonneDeCombat: { type: Boolean, default: false },
});

const dateLisible = computed(() => {
    const t = props.temps;
    if (!t) return null;

    return [t.date, t.moment, t.meteo].filter(Boolean).join(' · ');
});

/* ----- Le temps qu'il fait se voit, il ne se lit pas (8 décembre 2026). -----
 *
 * `temps.moment` et `temps.meteo` sont du TEXTE LIBRE écrit par le MJ : on
 * reconnaît des mots-clés côté navigateur, sans accents ni casse. Zéro
 * coût, zéro contrainte sur le MJ, et la nuance de sa prose est conservée.
 * UN MOT NON RECONNU NE DONNE AUCUNE ICÔNE, jamais celle d'à côté : c'est
 * la règle des infobulles de la fiche, et le texte reste, il n'a jamais
 * menti. Les icônes DOUBLENT la ligne (aria-hidden) : elle demeure la
 * source lisible par un lecteur d'écran.
 *
 * Dessinées en SVG dans le composant, comme partout : aucune police
 * d'icônes, aucun fichier distant, une partie doit pouvoir se jouer sans
 * Internet côté navigateur.
 */
const aplatir = (texte) =>
    String(texte ?? '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/\p{M}/gu, '');

/** L'ordre fait la priorité : « pluie d'orage » montre l'orage. */
const METEOS = [
    ['orage', ['orage', 'tonnerre', 'eclair', 'foudre', 'tempete']],
    ['neige', ['neige', 'flocon', 'blizzard']],
    ['gel', ['gel', 'givre', 'verglas', 'glace']],
    ['pluie', ['pluie', 'pleut', 'pluvieu', 'averse', 'crachin', 'bruine']],
    ['brume', ['brume', 'brouillard']],
    ['vent', ['vent', 'bourrasque', 'rafale']],
    ['nuage', ['nuage', 'couvert', 'voile', 'gris']],
    [
        'soleil',
        ['soleil', 'ensoleille', 'degage', 'radieu', 'beau temps', 'clair'],
    ],
];

const iconeMeteo = computed(() => {
    const texte = aplatir(props.temps?.meteo);
    if (!texte) return null;

    return (
        METEOS.find(([, mots]) =>
            mots.some((mot) => texte.includes(mot)),
        )?.[0] ?? null
    );
});

/** Sobre, à dessein : un soleil le jour, une lune le soir. Teinter le
    bandeau de l'heure a été écarté pour la même raison que le lavis des
    répliques : on lit cet écran deux heures d'affilée. */
const iconeMoment = computed(() => {
    const texte = aplatir(props.temps?.moment);
    if (!texte) return null;

    if (
        ['nuit', 'minuit', 'soir', 'crepuscule'].some((mot) =>
            texte.includes(mot),
        )
    ) {
        return 'lune';
    }

    if (
        ['aube', 'matin', 'midi', 'jour', 'apres-midi'].some((mot) =>
            texte.includes(mot),
        )
    ) {
        return 'soleil';
    }

    return null;
});

/** Chaque icône est une liste de tracés, même grammaire que BasculeTheme :
    24×24, trait 1.7, bouts ronds. */
const TRACES = {
    soleil: [
        'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z',
        'M12 2.5v2M12 19.5v2M4.6 4.6l1.4 1.4M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4',
    ],
    lune: ['M20.2 13.3A7.9 7.9 0 1 1 10.7 3.8a6.2 6.2 0 0 0 9.5 9.5Z'],
    nuage: [
        'M6.5 16.5h10a3.5 3.5 0 0 0 .3-7A5 5 0 0 0 7.2 8.3a3.8 3.8 0 0 0-.7 8.2Z',
    ],
    pluie: [
        'M6.5 13.5h10a3.5 3.5 0 0 0 .3-7A5 5 0 0 0 7.2 5.3a3.8 3.8 0 0 0-.7 8.2Z',
        'M8.5 16.5 7.5 19M12.5 16.5l-1 2.5M16.5 16.5l-1 2.5',
    ],
    orage: [
        'M6.5 13.5h10a3.5 3.5 0 0 0 .3-7A5 5 0 0 0 7.2 5.3a3.8 3.8 0 0 0-.7 8.2Z',
        'M12.5 14.5 10.5 18h3l-2 3.5',
    ],
    neige: [
        'M6.5 13.5h10a3.5 3.5 0 0 0 .3-7A5 5 0 0 0 7.2 5.3a3.8 3.8 0 0 0-.7 8.2Z',
        'M8 17h.01M12 19h.01M16 17h.01',
    ],
    gel: ['M12 4v16M5 8l14 8M19 8 5 16'],
    brume: ['M4 9.5h13M6.5 13.5h13M4 17.5h10'],
    vent: [
        'M3 8.5h9a2.4 2.4 0 1 0-2.4-2.4',
        'M3 12.5h13a2.4 2.4 0 1 1-2.4 2.4',
        'M3 16.5h7',
    ],
};

const adversaires = computed(() => props.combat?.adversaires ?? []);

const pourcentage = (adversaire) => {
    if (!adversaire.pv_max) return null;

    return Math.max(
        0,
        Math.min(100, Math.round((adversaire.pv / adversaire.pv_max) * 100)),
    );
};

/**
 * Les règles comptent les assaillants : chaque ennemi supplémentaire au
 * contact d'une même cible lui vaut −2 en Défense (section 4). Le MJ
 * applique le malus ; la table doit pouvoir le voir venir.
 */
const assaillantsPar = computed(() => {
    const compte = {};

    for (const a of adversaires.value) {
        if (!a.au_contact_de) continue;
        compte[a.au_contact_de] = (compte[a.au_contact_de] ?? 0) + 1;
    }

    return compte;
});

const encercles = computed(() =>
    Object.entries(assaillantsPar.value)
        .filter(([, n]) => n > 1)
        .map(([nom, n]) => ({ nom, malus: (n - 1) * 2 })),
);

const rien = computed(() => !dateLisible.value && !props.combat);
</script>

<template>
    <div
        v-if="!rien"
        class="police-panneau border-b border-parchemin-200 bg-parchemin-100 px-4 py-2 dark:border-encre-700 dark:bg-encre-800 sm:px-6"
    >
        <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
            <p
                v-if="dateLisible"
                class="texte-fiche flex flex-wrap items-center gap-x-1.5 text-stone-600 dark:text-stone-400"
            >
                <!-- Le moment et la météo, d'un coup d'œil : les icônes
                     DOUBLENT la ligne (aria-hidden), le texte reste la
                     source. Mot inconnu, aucune icône. -->
                <svg
                    v-if="iconeMoment"
                    :data-moment="iconeMoment"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    class="h-4 w-4 text-laiton-600 dark:text-laiton-400"
                    aria-hidden="true"
                >
                    <path
                        v-for="(d, i) in TRACES[iconeMoment]"
                        :key="i"
                        :d="d"
                    />
                </svg>
                <svg
                    v-if="iconeMeteo"
                    :data-meteo="iconeMeteo"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.7"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    class="h-4 w-4 text-stone-500 dark:text-stone-400"
                    aria-hidden="true"
                >
                    <path
                        v-for="(d, i) in TRACES[iconeMeteo]"
                        :key="i"
                        :d="d"
                    />
                </svg>
                <span class="text-stone-400 dark:text-stone-500"
                    >Nous sommes</span
                >
                {{ dateLisible }}
                <span
                    v-if="temps?.jours_ecoules"
                    class="text-stone-400 dark:text-stone-500"
                >
                    (jour {{ temps.jours_ecoules }})
                </span>
            </p>

            <p
                v-if="combat?.ordre?.length"
                class="texte-fiche ml-auto text-stone-600 dark:text-stone-400"
            >
                <span class="text-stone-400 dark:text-stone-500"
                    >Initiative</span
                >
                {{ combat.ordre.join(' › ') }}
            </p>
        </div>

        <!-- Les adversaires, tels que les personnages peuvent les VOIR : un
             ennemi dont ils ignorent la vigueur n'a pas de barre. -->
        <ul
            v-if="adversaires.length"
            class="mt-2 flex flex-wrap gap-x-5 gap-y-1.5"
            :class="colonneDeCombat ? 'xl:hidden' : ''"
        >
            <li
                v-for="adversaire in adversaires"
                :key="adversaire.nom"
                class="texte-fiche flex items-center gap-2"
            >
                <span class="text-stone-800 dark:text-stone-200">{{
                    adversaire.nom
                }}</span>

                <span
                    v-if="pourcentage(adversaire) !== null"
                    class="h-1.5 w-16 overflow-hidden rounded-full bg-stone-200 dark:bg-encre-700"
                    :title="`${adversaire.pv} / ${adversaire.pv_max} PV`"
                >
                    <span
                        class="block h-full rounded-full"
                        :class="
                            pourcentage(adversaire) <= 25
                                ? 'bg-red-600'
                                : 'bg-amber-600'
                        "
                        :style="{ width: pourcentage(adversaire) + '%' }"
                    ></span>
                </span>

                <span
                    v-else-if="adversaire.pv != null"
                    class="text-stone-500 dark:text-stone-400"
                >
                    {{ adversaire.pv }} PV
                </span>

                <span
                    v-if="adversaire.etat"
                    class="text-amber-800 dark:text-amber-300"
                >
                    {{ adversaire.etat }}
                </span>

                <span
                    v-if="adversaire.au_contact_de"
                    class="text-stone-400 dark:text-stone-500"
                >
                    → {{ adversaire.au_contact_de }}
                </span>
            </li>
        </ul>

        <p
            v-for="cible in encercles"
            :key="cible.nom"
            class="texte-fiche mt-1 text-red-700 dark:text-red-300"
            :class="colonneDeCombat ? 'xl:hidden' : ''"
        >
            {{ cible.nom }} est encerclé : −{{ cible.malus }} en Défense.
        </p>
    </div>
</template>

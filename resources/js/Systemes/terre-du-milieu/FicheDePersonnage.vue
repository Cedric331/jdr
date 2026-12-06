<script setup>
import { computed } from 'vue';
import Compagnons from '@/Components/Jeu/Compagnons.vue';

import Infobulle from '@/Components/Jeu/Infobulle.vue';
import SectionRepliable from '@/Components/Jeu/SectionRepliable.vue';
import Barre from '@/Components/Jeu/Barre.vue';

const props = defineProps({
    /** Compagnons, troupes et montures de la partie (section 21). */
    compagnons: { type: Array, default: () => [] },
    fiche: Object,
    lienCreation: String,

    /**
     * Ce que chaque ligne veut dire, en mots des RÈGLES.
     *
     * Rien n'est rédigé ici : le serveur sert des citations littérales de
     * `docs/regles.md`, vérifiées par un test. Une glose approximative
     * serait une réinterprétation des règles qui ne dit pas son nom.
     */
    glossaire: { type: Object, default: () => ({}) },

    /** L'XP du niveau suivant, calculée sur la table des règles (§8). */
    prochainPalierXp: { type: Number, default: null },
});

const sheet = computed(() => props.fiche?.sheet ?? {});

/** Les catégories d'âge du document, rendues lisibles. */
const CATEGORIES_D_AGE = {
    jeune: 'jeune',
    adulte: 'adulte',
    mur: 'mûr',
    age: 'âgé',
    venerable: 'vénérable',
    ancien: 'ancien',
    'tres-ancien': 'très ancien',
};

/** Les quatre niveaux du document (section 19). */
const NIVEAUX = {
    aucun: 'Aucun',
    notions: 'Notions',
    courant: 'Courant',
    maitrise: 'Maîtrise',
};

/**
 * Les langues, toujours sous leur forme complète.
 *
 * Les fiches d'avant la version 2 des règles portent de simples chaînes :
 * les relever ici évite une colonne vide sur une partie en cours.
 */
const langues = computed(() =>
    (sheet.value.langues ?? []).map((l) =>
        typeof l === 'string' ? { nom: l, niveau: 'maitrise' } : l,
    ),
);

const categorieDAge = computed(
    () => CATEGORIES_D_AGE[sheet.value.age_categorie] ?? null,
);

/**
 * La barre Ombre et Lumière, de −10 à +10.
 *
 * Zéro est une valeur, pas une absence : on teste la présence du champ et
 * non sa vérité, sinon un personnage parfaitement neutre n'aurait pas de
 * barre du tout.
 */
const ombre = computed(() =>
    sheet.value.ombre_lumiere === undefined ||
    sheet.value.ombre_lumiere === null
        ? null
        : Number(sheet.value.ombre_lumiere),
);

/** Les cinq paliers du document (section 20). */
const paliergDAme = computed(() => {
    const v = ombre.value;
    if (v === null) return '';
    if (v >= 6) return 'Lumineux';
    if (v >= 2) return 'Juste';
    if (v >= -1) return 'Neutre';
    if (v >= -5) return 'Trouble';

    return 'Ombre';
});

// La barre va de −10 à +10 : on la ramène sur 0 à 100.
const ameSurCent = computed(() =>
    ombre.value === null ? 0 : ((ombre.value + 10) / 20) * 100,
);

const CARACS = [
    ['force', 'Force'],
    ['endurance', 'Endurance'],
    ['dexterite', 'Dextérité'],
    ['intelligence', 'Intelligence'],
    ['perception', 'Perception'],
    ['charisme', 'Charisme'],
];

const pv = computed(() => sheet.value.pv ?? { actuels: 0, max: 0 });

/** À un quart des PV ou moins : −3 à tous les jets (règles, section 5). */
const gravementBlesse = computed(
    () => pv.value.max > 0 && pv.value.actuels <= Math.floor(pv.value.max / 4),
);

const pourcentage = (part, tout) =>
    tout > 0 ? Math.min(100, Math.round((part / tout) * 100)) : 0;

/**
 * L'inventaire, rangé comme un sac l'est vraiment.
 *
 * Une liste à plat de quinze lignes ne se lit pas en pleine partie : on y
 * cherche une arme et on relit trois fois une corde. Le regroupement est
 * celui des règles (section 7), qui comptent justement les armes et les
 * protections à part des petits objets.
 *
 * La fiche accepte aussi des entrées en simple texte : une fiche ancienne
 * ne doit pas disparaître de l'écran parce qu'elle est moins détaillée.
 */
const groupes = computed(() => {
    const armes = [];
    const protections = [];
    const objets = [];

    for (const brut of sheet.value.inventaire ?? []) {
        const objet = typeof brut === 'string' ? { nom: brut } : (brut ?? {});

        if (objet.degats != null && objet.degats !== '') armes.push(objet);
        else if (objet.protection != null && objet.protection !== '')
            protections.push(objet);
        else objets.push(objet);
    }

    return [
        { cle: 'armes', titre: 'Armes', objets: armes },
        { cle: 'protections', titre: 'Protections', objets: protections },
        { cle: 'objets', titre: 'Sac', objets: objets },
    ].filter((groupe) => groupe.objets.length > 0);
});

const sacVide = computed(() => groupes.value.length === 0);

/** L'entrée du glossaire, ou rien : une fiche doit s'afficher sans lui. */
const glose = (cle) => props.glossaire?.[cle] ?? null;

/**
 * Pose un point final s'il en manque un.
 *
 * Les citations des règles sont parfois des cellules de tableau, sans
 * ponctuation. Coller deux phrases sans séparation les rend illisibles, et
 * retoucher une citation est hors de question.
 */
const ponctue = (texte) => (/[.!?…]$/.test(texte.trim()) ? texte : `${texte}.`);

/**
 * La glose d'une caractéristique : ce à quoi elle sert, puis comment elle
 * se joue. Les deux citations viennent de sections différentes et ne se
 * terminent pas forcément par un point : on le pose ici plutôt que de
 * retoucher une citation.
 */
const texteDeCarac = (cle) => {
    const sert = glose(cle)?.texte ?? '';
    const jet = glose('jet')?.texte ?? '';

    return `Sert à : ${ponctue(sert)} ${jet}`.trim();
};

const PROGRESSION = [
    {
        cle: 'defense',
        libelle: 'Défense',
        valeur: () => sheet.value.defense ?? '—',
    },
    { cle: 'niveau', libelle: 'Niveau', valeur: () => sheet.value.niveau ?? 1 },
    { cle: 'xp', libelle: 'XP', valeur: () => sheet.value.xp ?? 0 },
    {
        cle: 'argent',
        libelle: 'Argent',
        valeur: () => `${sheet.value.argent_pa ?? 0} pa`,
    },
];

/**
 * Le texte d'une infobulle de progression.
 *
 * L'XP y gagne ce qu'une citation ne peut pas dire : le palier du niveau
 * suivant dépend du niveau, et c'est le serveur qui l'a calculé sur la
 * table des règles.
 */
const texteDe = (cle) => {
    const base = glose(cle)?.texte ?? '';

    if (cle !== 'xp' || props.prochainPalierXp === null) return base;

    return `${base} Niveau suivant à ${props.prochainPalierXp} XP.`;
};

/**
 * Ce qu'une infobulle d'objet a de vrai à dire.
 *
 * La `note` vient du MJ, qui décrit l'objet dans la fiche. Le reste cite
 * les règles. S'il n'y a ni l'une ni l'autre, pas d'infobulle : mieux vaut
 * rien qu'une phrase inventée.
 */
const gloseObjet = (objet) => {
    const morceaux = [];

    // La note du MJ est une phrase libre : elle ne finit pas toujours par
    // un point, et le coller nous évite de retoucher ce qu'il a écrit.
    if (objet.note) morceaux.push(ponctue(objet.note));
    if (objet.solidite != null) morceaux.push(glose('solidite')?.texte);

    return morceaux.filter(Boolean).join(' ') || null;
};
</script>

<template>
    <div v-if="fiche" class="texte-fiche space-y-5 p-4">
        <!-- L'ex-libris : le nom au centre, en serif, sa lignée dessous, et
             un filet de laiton court. La page de garde du personnage, pas
             la première ligne d'une liste. -->
        <div class="text-center">
            <h3 class="titre-ouvrage text-xl">
                {{ fiche.name }}
            </h3>
            <p class="mention mt-0.5 normal-case tracking-normal">
                {{ sheet.peuple }} · {{ sheet.role }}
                <span v-if="sheet.statut"> · {{ sheet.statut }}</span>
                <span v-if="sheet.age">
                    · {{ sheet.age }} ans<template v-if="categorieDAge">
                        ({{ categorieDAge }})</template
                    ></span
                >
            </p>
            <span
                class="mx-auto mt-2 block h-px w-16 bg-gradient-to-r from-transparent via-laiton-500/70 to-transparent"
                aria-hidden="true"
            ></span>
        </div>

        <!-- Les deux chiffres qu'on regarde pendant un combat, côte à côte :
             ce qu'il reste à encaisser, et ce qu'il faut toucher. -->
        <div>
            <div class="flex items-baseline justify-between gap-3">
                <Infobulle
                    v-if="glose('pv')"
                    :titre="glose('pv').titre"
                    :texte="glose('pv').texte"
                    :source="glose('pv').section"
                    class="text-stone-600 dark:text-stone-400"
                >
                    Points de vie
                </Infobulle>
                <span v-else class="text-stone-600 dark:text-stone-400">
                    Points de vie
                </span>
                <span
                    class="font-mono"
                    :class="
                        gravementBlesse
                            ? 'text-red-700 dark:text-red-300'
                            : 'text-stone-800 dark:text-stone-200'
                    "
                >
                    {{ pv.actuels }} / {{ pv.max }}
                </span>
            </div>
            <Barre
                class="mt-1"
                hauteur="h-2"
                :pourcentage="pourcentage(pv.actuels, pv.max)"
                :couleur="gravementBlesse ? 'bg-red-600' : 'bg-emerald-600'"
                :libelle="`${pv.actuels} points de vie sur ${pv.max}`"
            />
            <p
                v-if="gravementBlesse"
                class="mt-1 text-red-700 dark:text-red-300"
            >
                Blessure grave : −3 à tous les jets.
            </p>
        </div>

        <!-- L'ÉQUIPEMENT, avant les caractéristiques.

             C'est ce qu'un joueur consulte le plus souvent en jeu : il
             cherche ce qu'il a sur lui pour décider de son action. Les
             caractéristiques, elles, ne changent pour ainsi dire jamais. -->
        <SectionRepliable titre="Équipement" cle="tdm-equipement">
            <!-- La charge reste lisible meme section repliee : elle decide
                 d'un -3 a tous les jets, on ne doit pas avoir a deplier
                 pour savoir qu'on est en surcharge. -->
            <template v-if="sheet.charge && glose('charge')" #resume>
                <Infobulle
                    v-if="sheet.charge && glose('charge')"
                    :titre="glose('charge').titre"
                    :texte="glose('charge').texte"
                    :source="glose('charge').section"
                    class="font-mono normal-case tracking-normal"
                    :class="
                        sheet.charge.surcharge
                            ? 'text-amber-700 dark:text-amber-400'
                            : 'text-stone-500 dark:text-stone-400'
                    "
                >
                    {{ sheet.charge.occupes }}/{{ sheet.charge.max }} empl.
                </Infobulle>
            </template>

            <!-- La charge décide d'un −3 à tous les jets : elle se voit
                 d'un coup d'œil, comme les points de vie, et pas au prix
                 d'une soustraction mentale. -->
            <Barre
                v-if="sheet.charge"
                class="mt-1.5"
                :pourcentage="
                    pourcentage(sheet.charge.occupes, sheet.charge.max)
                "
                :couleur="
                    sheet.charge.surcharge
                        ? 'bg-amber-600'
                        : 'bg-stone-400 dark:bg-stone-500'
                "
                :libelle="`${sheet.charge.occupes} emplacements occupés sur ${sheet.charge.max}`"
            />

            <p
                v-if="sheet.charge?.surcharge"
                class="mt-1.5 rounded border border-amber-200 bg-amber-50 px-2 py-1 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200"
            >
                Surchargé : −3 à tous les jets tant que le sac n'est pas allégé.
            </p>

            <p v-if="sacVide" class="mt-2 text-stone-500 dark:text-stone-400">
                Les mains vides.
            </p>

            <div v-else class="mt-3 space-y-3">
                <div v-for="groupe in groupes" :key="groupe.cle">
                    <h5
                        class="text-[11px] uppercase tracking-wide text-stone-400 dark:text-stone-500"
                    >
                        {{ groupe.titre }}
                    </h5>
                    <ul
                        class="mt-0.5 divide-y divide-stone-200/70 dark:divide-encre-700/70"
                    >
                        <li
                            v-for="(objet, i) in groupe.objets"
                            :key="i"
                            class="flex items-baseline justify-between gap-3 py-1"
                        >
                            <!-- La note vient du MJ : c'est la seule
                                 description d'objet que la fiche porte. -->
                            <Infobulle
                                v-if="gloseObjet(objet)"
                                :titre="objet.nom"
                                :texte="gloseObjet(objet)"
                                :source="
                                    objet.solidite != null
                                        ? glose('solidite')?.section
                                        : null
                                "
                                class="text-stone-700 dark:text-stone-300"
                            >
                                {{ objet.nom }}
                            </Infobulle>
                            <span
                                v-else
                                class="text-stone-700 dark:text-stone-300"
                            >
                                {{ objet.nom }}
                            </span>

                            <!-- Une seule colonne de chiffres, alignée :
                                 c'est ce qui rend une liste scannable. -->
                            <span
                                class="shrink-0 whitespace-nowrap font-mono text-xs text-stone-500 dark:text-stone-400"
                            >
                                <template v-if="objet.quantite > 1">
                                    ×{{ objet.quantite }}
                                </template>

                                <Infobulle
                                    v-if="objet.degats && glose('degats')"
                                    :titre="glose('degats').titre"
                                    :texte="glose('degats').texte"
                                    :source="glose('degats').section"
                                >
                                    {{ objet.degats }}
                                </Infobulle>
                                <Infobulle
                                    v-else-if="
                                        objet.protection && glose('protection')
                                    "
                                    :titre="glose('protection').titre"
                                    :texte="glose('protection').texte"
                                    :source="glose('protection').section"
                                >
                                    −{{ objet.protection }}
                                </Infobulle>

                                <!-- La solidité décide de la casse : à 0
                                     l'objet est brisé et inutilisable. -->
                                <Infobulle
                                    v-if="
                                        objet.solidite != null &&
                                        glose('solidite')
                                    "
                                    :titre="glose('solidite').titre"
                                    :texte="glose('solidite').texte"
                                    :source="glose('solidite').section"
                                    class="ml-1 opacity-70"
                                >
                                    ◈{{ objet.solidite }}
                                </Infobulle>
                            </span>
                        </li>
                    </ul>
                </div>
            </div>

            <p
                v-if="!sacVide"
                class="mt-2 text-[11px] leading-snug text-stone-400 dark:text-stone-500"
            >
                Armes, protections et objets encombrants occupent un emplacement
                chacun ; les petits objets se rangent par cinq.
            </p>
        </SectionRepliable>

        <SectionRepliable
            v-if="sheet.talents?.length"
            titre="Talents"
            cle="tdm-talents"
        >
            <!-- Le « +3 » en bout de ligne ne dit ni quand il s'applique,
                 ni qu'un talent de combat ne vaut que pour un type d'arme,
                 ni qu'on en gagne un tous les deux niveaux. -->
            <p v-if="glose('talent')" class="mb-1">
                <Infobulle
                    :titre="glose('talent').titre"
                    :texte="glose('talent').texte"
                    :source="glose('talent').section"
                    class="text-stone-400 dark:text-stone-500"
                >
                    Ce que vaut un talent
                </Infobulle>
            </p>
            <ul class="space-y-0.5">
                <li
                    v-for="t in sheet.talents"
                    :key="t"
                    class="flex items-baseline justify-between gap-2"
                >
                    <span class="text-stone-700 dark:text-stone-300">{{
                        t
                    }}</span>
                    <span class="text-stone-400 dark:text-stone-500">+3</span>
                </li>
            </ul>
        </SectionRepliable>

        <!-- La suite, sous les talents : on la consulte en voyage et en
             combat, plus souvent que les caracteristiques. -->
        <Compagnons :compagnons="compagnons" />

        <SectionRepliable
            v-if="langues.length"
            titre="Langues"
            cle="tdm-langues"
        >
            <ul class="space-y-0.5">
                <li
                    v-for="l in langues"
                    :key="l.nom"
                    class="flex items-baseline justify-between gap-2"
                >
                    <span class="text-stone-700 dark:text-stone-300">
                        {{ l.nom }}
                    </span>
                    <!-- Le niveau n'est pas un ornement : il décide d'un
                         −5 ou d'un +2 au Charisme dans cette langue, et
                         rien à l'écran ne le disait. -->
                    <span
                        class="text-xs"
                        :class="
                            l.niveau === 'maitrise'
                                ? 'text-emerald-700 dark:text-emerald-400'
                                : 'text-stone-500 dark:text-stone-400'
                        "
                    >
                        <Infobulle
                            v-if="glose('langue')"
                            :titre="glose('langue').titre"
                            :texte="glose('langue').texte"
                            :source="glose('langue').section"
                        >
                            {{ NIVEAUX[l.niveau] ?? l.niveau }}
                        </Infobulle>
                        <template v-else>
                            {{ NIVEAUX[l.niveau] ?? l.niveau }}
                        </template>
                    </span>
                </li>
            </ul>
        </SectionRepliable>

        <!-- La barre d'âme. Elle décide de bonus et de malus au Charisme,
             donc elle se voit, comme les PV et la charge. -->
        <section
            v-if="ombre !== null"
            class="border-t border-parchemin-200 pt-4 dark:border-encre-700"
        >
            <h4 class="mention flex items-baseline justify-between gap-2">
                <!-- Le palier décide de bonus et de malus au Charisme, et
                     −10 n'est pas un chiffre bas : c'est la fin du
                     personnage. -->
                <Infobulle
                    v-if="glose('ombre')"
                    :titre="glose('ombre').titre"
                    :texte="glose('ombre').texte"
                    :source="glose('ombre').section"
                >
                    Ombre et Lumière
                </Infobulle>
                <span v-else>Ombre et Lumière</span>
                <span class="text-stone-500 dark:text-stone-400">
                    {{ ombre > 0 ? '+' : '' }}{{ ombre }} · {{ paliergDAme }}
                </span>
            </h4>
            <Barre
                class="mt-1.5 w-full"
                fond="bg-parchemin-200 dark:bg-encre-700"
                :pourcentage="ameSurCent"
                :couleur="
                    ombre < 0 ? 'bg-cire-500' : 'bg-amber-400 dark:bg-amber-500'
                "
                :libelle="`Ombre et Lumière : ${ombre} sur une échelle de −10 à +10`"
            />
        </section>

        <SectionRepliable titre="Caractéristiques" cle="tdm-caracs">
            <!-- `auto-fit` plutôt qu'un nombre de colonnes figé : le panneau
                 se redimensionne, la grille doit suivre sans qu'on lui dise
                 à quelle largeur changer d'avis. -->
            <dl
                class="grid gap-x-4 gap-y-1"
                style="
                    grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
                "
            >
                <div
                    v-for="[cle, libelle] in CARACS"
                    :key="cle"
                    class="flex items-baseline justify-between gap-2"
                >
                    <dt class="text-stone-600 dark:text-stone-400">
                        <Infobulle
                            v-if="glose(cle)"
                            :titre="glose(cle).titre"
                            :texte="texteDeCarac(cle)"
                            :source="glose(cle).section"
                        >
                            {{ libelle }}
                        </Infobulle>
                        <template v-else>{{ libelle }}</template>
                    </dt>
                    <dd class="font-mono text-stone-800 dark:text-stone-200">
                        {{ sheet.caracteristiques?.[cle] ?? '—' }}
                    </dd>
                </div>
            </dl>
        </SectionRepliable>

        <SectionRepliable titre="Progression" cle="tdm-progression">
            <dl
                class="grid gap-x-4 gap-y-1"
                style="
                    grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
                "
            >
                <div
                    v-for="ligne in PROGRESSION"
                    :key="ligne.cle"
                    class="flex items-baseline justify-between gap-2"
                >
                    <dt class="text-stone-600 dark:text-stone-400">
                        <Infobulle
                            v-if="glose(ligne.cle)"
                            :titre="glose(ligne.cle).titre"
                            :texte="texteDe(ligne.cle)"
                            :source="glose(ligne.cle).section"
                        >
                            {{ ligne.libelle }}
                        </Infobulle>
                        <template v-else>{{ ligne.libelle }}</template>
                    </dt>
                    <dd class="font-mono text-stone-800 dark:text-stone-200">
                        {{ ligne.valeur() }}
                    </dd>
                </div>
            </dl>
        </SectionRepliable>

        <SectionRepliable
            v-if="sheet.sequelles?.length"
            titre="Séquelles"
            cle="tdm-sequelles"
        >
            <p v-if="glose('sequelle')" class="mb-1">
                <Infobulle
                    :titre="glose('sequelle').titre"
                    :texte="glose('sequelle').texte"
                    :source="glose('sequelle').section"
                    class="text-stone-400 dark:text-stone-500"
                >
                    D'où elles viennent
                </Infobulle>
            </p>
            <ul
                class="list-inside list-disc text-stone-700 dark:text-stone-300"
            >
                <li v-for="(s, i) in sheet.sequelles" :key="i">{{ s }}</li>
            </ul>
        </SectionRepliable>

        <!-- Le passé se lit entre les séances, pas en plein combat :
             replié par défaut. -->
        <SectionRepliable
            v-if="sheet.passe"
            titre="Passé"
            cle="tdm-passe"
            :replie-par-defaut="true"
        >
            <p class="whitespace-pre-line text-stone-700 dark:text-stone-300">
                {{ sheet.passe }}
            </p>
        </SectionRepliable>
    </div>

    <div
        v-else
        class="space-y-3 p-4 text-sm text-stone-500 dark:text-stone-400"
    >
        <p>Vous n'avez pas encore de personnage dans cette partie.</p>
        <a
            v-if="lienCreation"
            :href="lienCreation"
            class="inline-block rounded-md bg-stone-800 px-3 py-1.5 text-sm font-semibold text-white hover:bg-stone-700 dark:bg-parchemin-100 dark:text-encre-900 dark:hover:bg-parchemin-50"
        >
            Créer mon personnage
        </a>
    </div>
</template>

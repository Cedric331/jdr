<script setup>
import { computed } from 'vue';
import Barre from '@/Components/Jeu/Barre.vue';
import Compagnons from '@/Components/Jeu/Compagnons.vue';
import Infobulle from '@/Components/Jeu/Infobulle.vue';

/**
 * La fiche de D&D 5e, telle que le joueur la lit pendant deux heures.
 *
 * L'ordre suit ce qu'on consulte le plus souvent en jeu, pas l'ordre du
 * document : les points de vie et la classe d'armure d'abord, parce que ce
 * sont les deux chiffres qu'on regarde à chaque round ; les compétences
 * ensuite, parce qu'un test tombe à tout moment ; les caractéristiques
 * brutes à la fin, parce qu'elles ne changent pour ainsi dire jamais.
 */
const props = defineProps({
    compagnons: { type: Array, default: () => [] },
    fiche: Object,
    lienCreation: String,

    /**
     * Ce que chaque ligne veut dire, en mots du DOCUMENT.
     *
     * Rien n'est rédigé ici : le serveur sert des citations littérales du
     * pack, vérifiées par un test, et à part ce qui se calcule.
     */
    glossaire: { type: Object, default: () => ({}) },

    /**
     * Ce que disent les entrées du pack pour CETTE fiche : à quoi sert
     * une aptitude, un sort, un objet ramassé en chemin. Rangées par le
     * serveur sous le texte exact qu'on affiche, donc rien à normaliser
     * ici : le faire ouvrirait la porte à ce que les deux divergent.
     */
    notices: { type: Object, default: () => ({}) },
    prochainPalierXp: { type: Number, default: null },
});

const sheet = computed(() => props.fiche?.sheet ?? {});
const deduit = computed(() => sheet.value.deduit ?? {});

const glose = (cle) => props.glossaire?.[cle] ?? null;

/** La notice d'une ligne, ou rien : une fiche doit s'afficher sans elles. */
const notice = (texte) => props.notices?.[texte] ?? null;

const pv = computed(
    () => sheet.value.pv ?? { actuels: 0, max: 0, temporaires: 0 },
);

/** Mourant : à 0 PV on tombe, on ne meurt pas. Le compte décide. */
const mourant = computed(() => pv.value.max > 0 && pv.value.actuels === 0);

const jetsDeMort = computed(
    () => sheet.value.jets_de_mort ?? { succes: 0, echecs: 0 },
);

const gravementBlesse = computed(
    () => pv.value.max > 0 && pv.value.actuels <= Math.floor(pv.value.max / 2),
);

const pourcentage = (valeur, max) =>
    max > 0 ? Math.round((Math.max(0, valeur) / max) * 100) : 0;

const signe = (n) => (n >= 0 ? `+${n}` : `${n}`);

const ABREVIATIONS = {
    force: 'FOR',
    dexterite: 'DEX',
    constitution: 'CON',
    intelligence: 'INT',
    sagesse: 'SAG',
    charisme: 'CHA',
};

/**
 * Les noms accentués viennent du SERVEUR, qui les tient du document.
 * En garder une seconde copie ici, c'est accepter qu'elle dérive.
 */
const libelle = (cle) => deduit.value.libelles?.[cle] ?? cle;

const caracteristiques = computed(() =>
    Object.keys(ABREVIATIONS).map((cle) => ({
        cle,
        libelle: libelle(cle),
        abreviation: ABREVIATIONS[cle],
        valeur: sheet.value.caracteristiques?.[cle] ?? 10,
        modificateur: deduit.value.modificateurs?.[cle] ?? 0,
        sauvegarde: deduit.value.sauvegardes?.[cle] ?? 0,
        maitrisee: (sheet.value.maitrises?.sauvegardes ?? []).includes(cle),
    })),
);

/** Les compétences maîtrisées en tête : ce sont celles qu'on utilise. */
const competences = computed(() => {
    const maitrisees = sheet.value.maitrises?.competences ?? [];
    const expertises = sheet.value.maitrises?.expertises ?? [];

    return Object.entries(deduit.value.competences ?? {})
        .map(([cle, valeur]) => ({
            cle,
            libelle: libelle(cle),
            valeur,
            maitrisee: maitrisees.includes(cle),
            expertise: expertises.includes(cle),
        }))
        .sort(
            (a, b) =>
                Number(b.maitrisee) - Number(a.maitrisee) ||
                a.libelle.localeCompare(b.libelle),
        );
});

const emplacements = computed(() =>
    Object.entries(sheet.value.sorts?.emplacements ?? {})
        .map(([rang, etat]) => ({ rang: Number(rang), ...etat }))
        .filter((e) => e.max > 0)
        .sort((a, b) => a.rang - b.rang),
);

/**
 * Les sorts connus, mineurs d'abord.
 *
 * La fiche les portait sans jamais les montrer : un lanceur voyait ses
 * emplacements fondre sans pouvoir relire ce qu'il savait lancer.
 */
const sorts = computed(() =>
    [
        { cle: 'mineurs', titre: 'Sorts mineurs' },
        { cle: 'prepares', titre: 'Sorts préparés' },
    ]
        .map((rangee) => ({
            ...rangee,
            noms: (sheet.value.sorts?.[rangee.cle] ?? []).filter(Boolean),
        }))
        .filter((rangee) => rangee.noms.length > 0),
);

const desDeVie = computed(() => sheet.value.des_de_vie ?? null);
const etats = computed(() => sheet.value.etats ?? []);
const aptitudes = computed(() => sheet.value.aptitudes ?? []);

/**
 * L'inventaire, rangé comme un sac l'est vraiment.
 *
 * Une liste à plat ne se lit pas en pleine partie, et un sac de D&D est
 * justement le plus fourni des deux jeux : on y cherche une arme et on
 * relit trois fois une torche. Même regroupement que l'autre fiche :
 * armes, protections, puis le reste.
 *
 * Les objets sont des objets libres du document : on groupe sur les
 * champs quand le MJ les a donnés (`degats`, `ca`), et une entrée en
 * simple texte ou sans détail reste lisible dans le sac.
 */
const groupes = computed(() => {
    const armes = [];
    const protections = [];
    const objets = [];

    for (const brut of sheet.value.inventaire ?? []) {
        const objet = typeof brut === 'string' ? { nom: brut } : (brut ?? {});

        if (objet.degats != null && objet.degats !== '') armes.push(objet);
        else if (objet.ca != null && objet.ca !== '') protections.push(objet);
        else objets.push(objet);
    }

    return [
        { cle: 'armes', titre: 'Armes', objets: armes },
        { cle: 'protections', titre: 'Protections', objets: protections },
        { cle: 'objets', titre: 'Sac', objets: objets },
    ].filter((groupe) => groupe.objets.length > 0);
});

const sacVide = computed(() => groupes.value.length === 0);
</script>

<template>
    <div v-if="fiche" class="texte-fiche space-y-5 p-4">
        <div>
            <h3 class="titre-ouvrage text-lg">{{ fiche.name }}</h3>
            <p class="text-stone-500 dark:text-stone-400">
                {{ sheet.race
                }}<template v-if="sheet.sous_race">
                    ({{ sheet.sous_race }})</template
                >
                · {{ sheet.classe }}
                <!-- Le niveau porte son mode de progression : sans ce mot,
                     l'absence de barre d'XP se lit comme un oubli
                     d'affichage, alors que ce jeu monte aux étapes de
                     l'histoire et ne compte aucune expérience. -->
                <Infobulle
                    titre="Montée de niveau"
                    texte="La progression se fait aux étapes de l'histoire, pas à l'expérience comptée : le maître du jeu fait monter la table quand un chapitre se ferme. Il n'y a donc ni points d'XP ni palier à atteindre."
                >
                    niveau {{ sheet.niveau ?? 1 }}
                </Infobulle>
                <span v-if="sheet.alignement"> · {{ sheet.alignement }}</span>
            </p>
        </div>

        <!-- Les deux chiffres qu'on regarde à chaque round, côte à côte :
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
                    class="tabular-nums"
                    :class="
                        mourant
                            ? 'text-red-700 dark:text-red-300'
                            : 'text-stone-800 dark:text-stone-200'
                    "
                >
                    {{ pv.actuels }} / {{ pv.max }}
                    <template v-if="pv.temporaires > 0">
                        +{{ pv.temporaires }}</template
                    >
                </span>
            </div>
            <Barre
                class="mt-1"
                hauteur="h-2"
                :pourcentage="pourcentage(pv.actuels, pv.max)"
                :couleur="gravementBlesse ? 'bg-red-600' : 'bg-emerald-600'"
                :libelle="`${pv.actuels} points de vie sur ${pv.max}`"
            />

            <!-- À 0 PV, c'est le compte des sauvegardes qui décide de tout :
                 il passe devant le reste. -->
            <p
                v-if="mourant"
                class="mt-1 text-red-700 dark:text-red-300"
                role="status"
            >
                Inconscient et mourant : {{ jetsDeMort.succes }} réussite(s),
                {{ jetsDeMort.echecs }} échec(s) sur trois.
            </p>

            <div class="mt-2 flex items-baseline justify-between gap-3">
                <Infobulle
                    v-if="glose('ca')"
                    :titre="glose('ca').titre"
                    :texte="glose('ca').texte"
                    :source="glose('ca').section"
                    class="text-stone-600 dark:text-stone-400"
                >
                    Classe d’armure
                </Infobulle>
                <span v-else class="text-stone-600 dark:text-stone-400">
                    Classe d’armure
                </span>
                <span class="tabular-nums text-stone-800 dark:text-stone-200">
                    {{ sheet.ca ?? 10 }}
                </span>
            </div>

            <div
                class="mt-1 flex items-baseline justify-between gap-3 text-stone-500 dark:text-stone-400"
            >
                <span>Initiative · Perception passive</span>
                <span class="tabular-nums">
                    {{ signe(deduit.initiative ?? 0) }} ·
                    {{ deduit.perception_passive ?? 10 }}
                </span>
            </div>
        </div>

        <!-- États et épuisement : ils décident de l'avantage, du
             désavantage et de la vitesse. Ils se voient avant tout le reste
             des chiffres. -->
        <section v-if="etats.length || (sheet.epuisement ?? 0) > 0">
            <h4 class="mention">État</h4>
            <ul class="mt-1 flex flex-wrap gap-1.5">
                <li
                    v-for="etat in etats"
                    :key="etat"
                    class="rounded border border-amber-200 bg-amber-50 px-1.5 py-0.5 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200"
                >
                    <Infobulle
                        v-if="notice(etat)"
                        :titre="notice(etat).titre"
                        :texte="notice(etat).texte"
                        :source="notice(etat).section"
                    >
                        {{ etat }}
                    </Infobulle>
                    <template v-else>{{ etat }}</template>
                </li>
                <li
                    v-if="(sheet.epuisement ?? 0) > 0"
                    class="rounded border border-red-200 bg-red-50 px-1.5 py-0.5 text-red-900 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200"
                >
                    épuisement {{ sheet.epuisement }}
                </li>
            </ul>
        </section>

        <!-- L'ÉQUIPEMENT, juste sous les PV et la CA.

             C'est ce qu'un joueur consulte le plus souvent en jeu : il
             cherche ce qu'il a sur lui pour décider de son action. Les
             caractéristiques, elles, ne changent pour ainsi dire jamais. -->
        <section>
            <h4 class="mention flex items-baseline justify-between gap-2">
                <span>Équipement</span>
                <span
                    v-if="sheet.argent_po != null"
                    class="tabular-nums text-stone-500 dark:text-stone-400"
                >
                    {{ sheet.argent_po }} po
                </span>
            </h4>

            <p v-if="sacVide" class="mt-1 text-stone-500 dark:text-stone-400">
                Les mains vides.
            </p>

            <div v-else class="mt-1.5 space-y-3">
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
                                v-if="objet.note || notice(objet.nom)"
                                :titre="objet.nom"
                                :texte="objet.note ?? notice(objet.nom).texte"
                                :source="
                                    objet.note
                                        ? null
                                        : notice(objet.nom).section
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
                                class="shrink-0 whitespace-nowrap text-xs tabular-nums text-stone-500 dark:text-stone-400"
                            >
                                <template v-if="objet.quantite > 1">
                                    ×{{ objet.quantite }}
                                </template>
                                <template v-if="objet.degats">
                                    {{ objet.degats }}
                                </template>
                                <template v-else-if="objet.ca">
                                    CA {{ objet.ca }}
                                </template>
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <!-- La magie, quand il y en a. Les emplacements se consultent à
             chaque sort lancé : ils viennent avant les compétences. -->
        <section
            v-if="emplacements.length || sorts.length || sheet.concentration"
        >
            <h4 class="mention flex items-baseline justify-between gap-2">
                <span>Magie</span>
                <span
                    v-if="sheet.sorts?.dd_sauvegarde"
                    class="text-stone-500 dark:text-stone-400"
                >
                    DD {{ sheet.sorts.dd_sauvegarde }} ·
                    {{ signe(sheet.sorts.bonus_attaque ?? 0) }} à l’attaque
                </span>
            </h4>

            <p
                v-if="sheet.concentration?.sort"
                class="mt-1 text-stone-700 dark:text-stone-300"
            >
                Concentré sur <em>{{ sheet.concentration.sort }}</em>
            </p>

            <div v-for="rangee in sorts" :key="rangee.cle" class="mt-1.5">
                <h5
                    class="text-[11px] uppercase tracking-wide text-stone-400 dark:text-stone-500"
                >
                    {{ rangee.titre }}
                </h5>
                <ul class="mt-0.5 flex flex-wrap gap-x-2 gap-y-0.5">
                    <li
                        v-for="nom in rangee.noms"
                        :key="nom"
                        class="text-stone-700 after:text-stone-300 after:content-['·'] last:after:content-[''] dark:text-stone-300 dark:after:text-stone-600"
                    >
                        <Infobulle
                            v-if="notice(nom)"
                            :titre="notice(nom).titre"
                            :texte="notice(nom).texte"
                            :source="notice(nom).section"
                            class="mr-2"
                        >
                            {{ nom }}
                        </Infobulle>
                        <span v-else class="mr-2">{{ nom }}</span>
                    </li>
                </ul>
            </div>

            <ul class="mt-1.5 space-y-1">
                <li
                    v-for="e in emplacements"
                    :key="e.rang"
                    class="flex items-baseline gap-2"
                >
                    <span
                        class="w-14 shrink-0 text-stone-500 dark:text-stone-400"
                    >
                        Rang {{ e.rang }}
                    </span>
                    <Barre
                        class="flex-1"
                        :pourcentage="pourcentage(e.restants, e.max)"
                        couleur="bg-indigo-500"
                        :libelle="`${e.restants} emplacements de rang ${e.rang} sur ${e.max}`"
                    />
                    <span class="w-10 shrink-0 text-right tabular-nums">
                        {{ e.restants }}/{{ e.max }}
                    </span>
                </li>
            </ul>
        </section>

        <!-- Les compétences maîtrisées en tête : ce sont celles qu'on
             utilise, et le joueur ne doit pas les chercher dans dix-huit
             lignes. -->
        <section>
            <h4 class="mention">Compétences</h4>
            <div
                class="mt-1 grid gap-x-4 gap-y-0.5"
                style="
                    grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
                "
            >
                <div
                    v-for="c in competences"
                    :key="c.cle"
                    class="flex items-baseline justify-between gap-2"
                    :class="
                        c.maitrisee
                            ? 'text-stone-800 dark:text-stone-200'
                            : 'text-stone-500 dark:text-stone-400'
                    "
                >
                    <span>
                        <span v-if="c.expertise" aria-label="expertise">◆</span>
                        <span v-else-if="c.maitrisee" aria-label="maîtrisée"
                            >●</span
                        >
                        <span v-else class="opacity-0">○</span>
                        <Infobulle
                            v-if="notice(c.libelle)"
                            :titre="notice(c.libelle).titre"
                            :texte="notice(c.libelle).texte"
                            :source="notice(c.libelle).section"
                        >
                            {{ c.libelle }}
                        </Infobulle>
                        <template v-else>{{ c.libelle }}</template>
                    </span>
                    <span class="tabular-nums">{{ signe(c.valeur) }}</span>
                </div>
            </div>
        </section>

        <section>
            <h4 class="mention flex items-baseline justify-between gap-2">
                <span>Caractéristiques</span>
                <Infobulle
                    v-if="glose('bonus_maitrise')"
                    :titre="glose('bonus_maitrise').titre"
                    :texte="glose('bonus_maitrise').texte"
                    :source="glose('bonus_maitrise').section"
                    class="text-stone-500 dark:text-stone-400"
                >
                    maîtrise {{ signe(deduit.bonus_maitrise ?? 2) }}
                </Infobulle>
            </h4>
            <div
                class="mt-1 grid gap-x-4 gap-y-0.5"
                style="
                    grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
                "
            >
                <div
                    v-for="c in caracteristiques"
                    :key="c.cle"
                    class="flex items-baseline justify-between gap-2"
                >
                    <Infobulle
                        v-if="glose(c.cle)"
                        :titre="glose(c.cle).titre"
                        :texte="glose(c.cle).texte"
                        :source="glose(c.cle).section"
                        class="text-stone-600 dark:text-stone-400"
                    >
                        {{ c.libelle }}
                    </Infobulle>
                    <span v-else class="text-stone-600 dark:text-stone-400">
                        {{ c.libelle }}
                    </span>
                    <span class="tabular-nums">
                        {{ c.valeur }}
                        <span class="text-stone-500 dark:text-stone-400">
                            ({{ signe(c.modificateur) }})
                        </span>
                        <span
                            class="ml-1"
                            :class="
                                c.maitrisee
                                    ? 'text-stone-800 dark:text-stone-200'
                                    : 'text-stone-400 dark:text-stone-500'
                            "
                            :title="`Sauvegarde de ${c.libelle}`"
                        >
                            sauv. {{ signe(c.sauvegarde) }}
                        </span>
                    </span>
                </div>
            </div>
        </section>

        <section v-if="desDeVie && desDeVie.total">
            <h4 class="mention flex items-baseline justify-between gap-2">
                <Infobulle
                    v-if="glose('des_de_vie')"
                    :titre="glose('des_de_vie').titre"
                    :texte="glose('des_de_vie').texte"
                    :source="glose('des_de_vie').section"
                >
                    Dés de vie
                </Infobulle>
                <span v-else>Dés de vie</span>
                <span class="tabular-nums text-stone-500 dark:text-stone-400">
                    {{ desDeVie.restants }}/{{ desDeVie.total }} d{{
                        desDeVie.face
                    }}
                </span>
            </h4>
            <Barre
                class="mt-1.5"
                :pourcentage="pourcentage(desDeVie.restants, desDeVie.total)"
                couleur="bg-stone-400 dark:bg-stone-500"
                :libelle="`${desDeVie.restants} dés de vie sur ${desDeVie.total}`"
            />
        </section>

        <section v-if="aptitudes.length">
            <h4 class="mention">Aptitudes</h4>
            <ul class="mt-1 space-y-0.5">
                <li v-for="a in aptitudes" :key="a.nom">
                    <Infobulle
                        v-if="notice(a.nom)"
                        :titre="notice(a.nom).titre"
                        :texte="notice(a.nom).texte"
                        :source="notice(a.nom).section"
                    >
                        {{ a.nom }}
                    </Infobulle>
                    <template v-else>{{ a.nom }}</template>
                </li>
            </ul>
        </section>

        <Compagnons v-if="compagnons.length" :compagnons="compagnons" />
    </div>

    <div
        v-else
        class="texte-fiche space-y-3 p-4 text-stone-600 dark:text-stone-400"
    >
        <p>Vous n’avez pas encore de personnage.</p>
        <a
            v-if="lienCreation"
            :href="lienCreation"
            class="underline hover:text-stone-900 dark:hover:text-stone-100"
        >
            En créer un
        </a>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import Barre from '@/Components/Jeu/Barre.vue';
import Compagnons from '@/Components/Jeu/Compagnons.vue';
import Infobulle from '@/Components/Jeu/Infobulle.vue';
import SectionRepliable from '@/Components/Jeu/SectionRepliable.vue';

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

/** Ce que la section des compétences annonce une fois repliée. */
const competencesMaitrisees = computed(
    () => competences.value.filter((c) => c.maitrisee).length,
);

/**
 * Les trois scores qu'on relit à chaque round.
 *
 * En tuiles et non en lignes : une liste « étiquette : valeur » se lit mot
 * à mot, une tuile se reconnaît à sa place et à la taille de son chiffre.
 * C'est toute la différence entre une fiche qu'on consulte et une fiche
 * qu'on déchiffre.
 *
 * La clé est celle du glossaire : la tuile va y chercher son explication
 * sans qu'on ait à la nommer deux fois.
 */
const tuilesDeCombat = computed(() => [
    { cle: 'ca', libelle: 'Défense', valeur: sheet.value.ca ?? 10 },
    {
        cle: 'initiative',
        libelle: 'Initiative',
        valeur: signe(deduit.value.initiative ?? 0),
    },
    {
        cle: 'perception_passive',
        libelle: 'Perception',
        valeur: deduit.value.perception_passive ?? 10,
    },
]);
const etats = computed(() => sheet.value.etats ?? []);
const aptitudes = computed(() => sheet.value.aptitudes ?? []);

/**
 * L'inventaire, rangé comme un sac l'est vraiment.
 *
 * Une liste à plat ne se lit pas en pleine partie, et le sac de D&D est le
 * plus fourni des deux jeux : on y cherche une arme et on relit trois fois
 * une torche.
 *
 * Le classement se fait sur la CATÉGORIE DU PACK, pas sur les champs de
 * la fiche. Le MJ n'écrit que des noms — « Cotte de mailles », « Hache
 * d'armes », rien de plus — et un classement qui cherchait `degats` ou
 * `ca` ne trouvait donc jamais rien : les neuf objets d'une fiche réelle
 * tombaient tous dans « Sac », armure et arbalète comprises.
 *
 * Or le pack sait ce qu'est chaque objet, et la notice le dit déjà. Les
 * champs restent un repli, pour une fiche où le MJ les aurait donnés.
 */
const RANGEMENT = [
    { cle: 'armes', titre: 'Armes', categories: ['Arme'] },
    { cle: 'protections', titre: 'Protections', categories: ['Armure'] },
    {
        cle: 'magiques',
        titre: 'Objets magiques',
        categories: ['Objet magique'],
    },
    { cle: 'outils', titre: 'Outils', categories: ['Outil'] },
    { cle: 'objets', titre: 'Sac', categories: [] },
];

const groupes = computed(() => {
    const paniers = Object.fromEntries(RANGEMENT.map((r) => [r.cle, []]));

    for (const brut of sheet.value.inventaire ?? []) {
        const objet = typeof brut === 'string' ? { nom: brut } : (brut ?? {});

        // La catégorie du pack vient de la notice, qui porte déjà la
        // source de l'entrée. Elle peut être « Arme » ou, pour un
        // paragraphe pris sous une entrée plus large, « Arme · Hache ».
        const categorie = (notice(objet.nom)?.section ?? '').split(' · ')[0];

        const range = RANGEMENT.find((r) => r.categories.includes(categorie));

        if (range) {
            paniers[range.cle].push(objet);

            continue;
        }

        // Repli sur les champs : une fiche ancienne, ou un objet inventé
        // que le MJ a pris la peine de chiffrer.
        if (objet.degats != null && objet.degats !== '') {
            paniers.armes.push(objet);
        } else if (objet.ca != null && objet.ca !== '') {
            paniers.protections.push(objet);
        } else {
            paniers.objets.push(objet);
        }
    }

    return RANGEMENT.map((r) => ({ ...r, objets: paniers[r.cle] })).filter(
        (groupe) => groupe.objets.length > 0,
    );
});

const sacVide = computed(() => groupes.value.length === 0);
</script>

<template>
    <div v-if="fiche" class="texte-fiche space-y-5 p-4">
        <!-- L'ex-libris : le nom au centre, en serif, sa lignée dessous,
             un filet de laiton court. Même page de garde que l'autre jeu. -->
        <div class="text-center">
            <h3 class="titre-ouvrage text-xl">{{ fiche.name }}</h3>
            <p class="mention mt-0.5 normal-case tracking-normal">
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
            <span
                class="mx-auto mt-2 block h-px w-16 bg-gradient-to-r from-transparent via-laiton-500/70 to-transparent"
                aria-hidden="true"
            ></span>
        </div>

        <!-- LE BANDEAU VITAL.

             Ce qu'on relit à chaque round, en tuiles plutôt qu'en lignes.
             Une liste « étiquette : valeur » se lit mot à mot ; une tuile
             se reconnaît à sa place et à la taille de son chiffre, et
             c'est ce qu'on veut d'une fiche qu'on consulte en jouant.

             Les trois scores d'abord, puis les deux RÉSERVES, qui ne se
             lisent pas de la même façon : un score est un nombre, une
             réserve est une proportion, et elle a donc une barre. -->
        <div class="grid grid-cols-3 gap-2">
            <div
                v-for="tuile in tuilesDeCombat"
                :key="tuile.cle"
                class="rounded-md border border-parchemin-200 bg-parchemin-100/50 px-2 py-1.5 text-center dark:border-encre-700 dark:bg-encre-800/50"
            >
                <Infobulle
                    v-if="glose(tuile.cle)"
                    :titre="glose(tuile.cle).titre"
                    :texte="glose(tuile.cle).texte"
                    :source="glose(tuile.cle).section"
                    class="mention block"
                >
                    {{ tuile.libelle }}
                </Infobulle>
                <span v-else class="mention block">
                    {{ tuile.libelle }}
                </span>
                <span
                    class="block font-mono text-xl tabular-nums leading-tight text-stone-900 dark:text-stone-100"
                >
                    {{ tuile.valeur }}
                </span>
            </div>
        </div>

        <div class="space-y-2">
            <!-- Les points de vie, et le seul endroit de la fiche où un
                 chiffre vire au rouge : à 0 on tombe, et le compte des
                 sauvegardes passe devant tout le reste. -->
            <div>
                <div class="flex items-baseline justify-between gap-3">
                    <Infobulle
                        v-if="glose('pv')"
                        :titre="glose('pv').titre"
                        :texte="glose('pv').texte"
                        :source="glose('pv').section"
                        class="mention"
                    >
                        Points de vie
                    </Infobulle>
                    <span v-else class="mention"> Points de vie </span>
                    <span
                        class="font-mono tabular-nums"
                        :class="
                            mourant
                                ? 'text-red-700 dark:text-red-300'
                                : 'text-stone-800 dark:text-stone-200'
                        "
                    >
                        {{ pv.actuels
                        }}<span class="text-stone-400 dark:text-stone-500"
                            >/{{ pv.max }}</span
                        >
                        <!-- Ils absorbent avant les PV et ne se soignent
                             pas : un « +7 » sans explication se lit comme
                             un bonus ordinaire. -->
                        <template v-if="pv.temporaires > 0">
                            <Infobulle
                                v-if="glose('pv_temporaires')"
                                :titre="glose('pv_temporaires').titre"
                                :texte="glose('pv_temporaires').texte"
                                :source="glose('pv_temporaires').section"
                                class="text-emerald-700 dark:text-emerald-400"
                                >+{{ pv.temporaires }}</Infobulle
                            ><span
                                v-else
                                class="text-emerald-700 dark:text-emerald-400"
                            >
                                +{{ pv.temporaires }}</span
                            ></template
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

                <!-- À 0 PV, c'est le compte des sauvegardes qui décide de
                     tout : il passe devant le reste. -->
                <p
                    v-if="mourant"
                    class="mt-1 rounded border border-red-200 bg-red-50 px-2 py-1 text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300"
                    role="status"
                >
                    Inconscient et mourant :
                    {{ jetsDeMort.succes }} réussite(s),
                    {{ jetsDeMort.echecs }} échec(s) sur trois.
                </p>
            </div>

            <!-- Les emplacements de sorts, pour qui en a : c'est une
                 réserve au même titre que les points de vie, elle se vide
                 au cours de la séance et décide de ce qu'on peut encore
                 faire. Elle vivait repliée sous « Magie », alors qu'un
                 lanceur la consulte plus souvent que sa liste de sorts.
                 Vide, pas une ligne : un guerrier ne la voit jamais. -->
            <!-- Même présentation que les points de vie et les dés de vie :
                 le libellé au-dessus, la barre en dessous. Sur une ligne,
                 cette réserve ne se lisait pas comme ses deux voisines. Et
                 « Sorts de niveau N » plutôt que « Rang N » : le rang ne
                 disait pas de quoi il était le rang. -->
            <div v-for="e in emplacements" :key="`rang-${e.rang}`">
                <div class="flex items-baseline justify-between gap-3">
                    <Infobulle
                        v-if="glose('emplacements')"
                        :titre="glose('emplacements').titre"
                        :texte="glose('emplacements').texte"
                        :source="glose('emplacements').section"
                        class="mention"
                    >
                        Sorts de niveau {{ e.rang }}
                    </Infobulle>
                    <span v-else class="mention">
                        Sorts de niveau {{ e.rang }}
                    </span>
                    <span
                        class="font-mono tabular-nums text-stone-800 dark:text-stone-200"
                    >
                        {{ e.restants
                        }}<span class="text-stone-400 dark:text-stone-500"
                            >/{{ e.max }}</span
                        >
                    </span>
                </div>
                <Barre
                    class="mt-1"
                    :pourcentage="pourcentage(e.restants, e.max)"
                    couleur="bg-indigo-500"
                    :libelle="`${e.restants} emplacements de sorts de niveau ${e.rang} sur ${e.max}`"
                />
            </div>

            <!-- L'autre réserve, et elle se lit comme la première : c'est
                 ce qu'un repos court permet de récupérer. Elle vivait tout
                 en bas de la fiche, entre les caractéristiques et les
                 aptitudes, loin de ce à quoi elle sert. -->
            <div v-if="desDeVie && desDeVie.total">
                <div class="flex items-baseline justify-between gap-3">
                    <Infobulle
                        v-if="glose('des_de_vie')"
                        :titre="glose('des_de_vie').titre"
                        :texte="glose('des_de_vie').texte"
                        :source="glose('des_de_vie').section"
                        class="mention"
                    >
                        Dés de vie
                    </Infobulle>
                    <span v-else class="mention"> Dés de vie </span>
                    <span
                        class="font-mono tabular-nums text-stone-800 dark:text-stone-200"
                    >
                        {{ desDeVie.restants
                        }}<span class="text-stone-400 dark:text-stone-500"
                            >/{{ desDeVie.total }}</span
                        >
                        d{{ desDeVie.face }}
                    </span>
                </div>
                <Barre
                    class="mt-1"
                    :pourcentage="
                        pourcentage(desDeVie.restants, desDeVie.total)
                    "
                    couleur="bg-stone-400 dark:bg-stone-500"
                    :libelle="`${desDeVie.restants} dés de vie sur ${desDeVie.total}`"
                />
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
                <!-- Six niveaux cumulatifs, du desavantage a la mort :
                     un « épuisement 3 » nu ne dit pas ce qu'il coute. -->
                <li
                    v-if="(sheet.epuisement ?? 0) > 0"
                    class="rounded border border-red-200 bg-red-50 px-1.5 py-0.5 text-red-900 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200"
                >
                    <Infobulle
                        v-if="glose('epuisement')"
                        :titre="glose('epuisement').titre"
                        :texte="glose('epuisement').texte"
                        :source="glose('epuisement').section"
                    >
                        épuisement {{ sheet.epuisement }}
                    </Infobulle>
                    <template v-else>
                        épuisement {{ sheet.epuisement }}
                    </template>
                </li>
            </ul>
        </section>

        <!-- L'ÉQUIPEMENT, juste sous les PV et la CA.

             C'est ce qu'un joueur consulte le plus souvent en jeu : il
             cherche ce qu'il a sur lui pour décider de son action. Les
             caractéristiques, elles, ne changent pour ainsi dire jamais. -->
        <SectionRepliable titre="Équipement" cle="dnd-equipement">
            <template v-if="sheet.argent_po != null" #resume>
                <span class="tabular-nums text-stone-500 dark:text-stone-400">
                    {{ sheet.argent_po }} po
                </span>
            </template>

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
        </SectionRepliable>

        <!-- La magie, quand il y en a. Les emplacements se consultent à
             chaque sort lancé : ils viennent avant les compétences. -->
        <SectionRepliable
            v-if="sorts.length || sheet.concentration"
            titre="Magie"
            cle="dnd-magie"
        >
            <template v-if="sheet.sorts?.dd_sauvegarde" #resume>
                <!-- Deux chiffres qu'on relit a chaque sort, et dont rien
                     ne disait d'ou ils venaient ni contre quoi ils se
                     jouent. -->
                <span class="text-stone-500 dark:text-stone-400">
                    <Infobulle
                        v-if="glose('dd_sorts')"
                        :titre="glose('dd_sorts').titre"
                        :texte="glose('dd_sorts').texte"
                        :source="glose('dd_sorts').section"
                    >
                        DD {{ sheet.sorts.dd_sauvegarde }}
                    </Infobulle>
                    <template v-else>
                        DD {{ sheet.sorts.dd_sauvegarde }}
                    </template>
                    ·
                    <Infobulle
                        v-if="glose('attaque_sort')"
                        :titre="glose('attaque_sort').titre"
                        :texte="glose('attaque_sort').texte"
                        :source="glose('attaque_sort').section"
                    >
                        {{ signe(sheet.sorts.bonus_attaque ?? 0) }} à l’attaque
                    </Infobulle>
                    <template v-else>
                        {{ signe(sheet.sorts.bonus_attaque ?? 0) }} à l’attaque
                    </template>
                </span>
            </template>

            <p
                v-if="sheet.concentration?.sort"
                class="mt-1 text-stone-700 dark:text-stone-300"
            >
                <!-- Un seul sort a la fois, et chaque coup recu menace de
                     le rompre : la regle qui coute le plus cher a oublier. -->
                <Infobulle
                    v-if="glose('concentration')"
                    :titre="glose('concentration').titre"
                    :texte="glose('concentration').texte"
                    :source="glose('concentration').section"
                >
                    Concentré
                </Infobulle>
                <template v-else>Concentré</template>
                sur <em>{{ sheet.concentration.sort }}</em>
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
        </SectionRepliable>

        <!-- Les compétences maîtrisées en tête : ce sont celles qu'on
             utilise, et le joueur ne doit pas les chercher dans dix-huit
             lignes. -->
        <SectionRepliable titre="Compétences" cle="dnd-competences">
            <!-- Repliée, une section doit encore dire quelque chose :
                 sinon le pli se paie d'un aller-retour pour savoir ce
                 qu'il cache, et personne ne replie plus rien. -->
            <template v-if="competencesMaitrisees" #resume>
                <span class="text-stone-500 dark:text-stone-400">
                    {{ competencesMaitrisees }} maîtrisée{{
                        competencesMaitrisees > 1 ? 's' : ''
                    }}
                </span>
            </template>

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
                    <span class="flex items-baseline gap-1.5">
                        <!-- Une colonne fixe pour la marque : sans elle,
                             les compétences maîtrisées commencent un cran
                             plus à gauche que les autres, et la liste perd
                             l'alignement qui la rend lisible d'un coup. -->
                        <span
                            class="w-2 shrink-0 text-center text-[10px] leading-none"
                            :class="
                                c.expertise
                                    ? 'text-laiton-600 dark:text-laiton-400'
                                    : ''
                            "
                        >
                            <template v-if="c.expertise"
                                ><span aria-label="expertise">◆</span></template
                            >
                            <template v-else-if="c.maitrisee"
                                ><span aria-label="maîtrisée">●</span></template
                            >
                        </span>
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
        </SectionRepliable>

        <!-- LES SIX CARACTÉRISTIQUES, en blocs.

             Elles se lisaient en prose : « Force 16 (+3) sauv. +5 », une
             ligne par caractéristique, à chercher mot à mot. C'est le bloc
             le plus reconnaissable d'une fiche de D&D, et celui qui se
             prête le mieux à une lecture d'un coup d'œil.

             Le MODIFICATEUR passe devant le score, parce que c'est lui
             qu'on ajoute à un jet : le score, on ne s'en sert presque
             jamais directement. -->
        <SectionRepliable titre="Caractéristiques" cle="dnd-caracs">
            <template #resume>
                <Infobulle
                    v-if="glose('bonus_maitrise')"
                    :titre="glose('bonus_maitrise').titre"
                    :texte="glose('bonus_maitrise').texte"
                    :source="glose('bonus_maitrise').section"
                    class="text-stone-500 dark:text-stone-400"
                >
                    maîtrise {{ signe(deduit.bonus_maitrise ?? 2) }}
                </Infobulle>
                <span v-else class="text-stone-500 dark:text-stone-400">
                    maîtrise {{ signe(deduit.bonus_maitrise ?? 2) }}
                </span>
            </template>

            <div
                class="grid gap-1.5"
                style="
                    grid-template-columns: repeat(
                        auto-fit,
                        minmax(5.5rem, 1fr)
                    );
                "
            >
                <div
                    v-for="c in caracteristiques"
                    :key="c.cle"
                    class="rounded-md border border-parchemin-200 px-1.5 py-1 text-center dark:border-encre-700"
                >
                    <Infobulle
                        v-if="glose(c.cle)"
                        :titre="glose(c.cle).titre"
                        :texte="glose(c.cle).texte"
                        :source="glose(c.cle).section"
                        class="mention block"
                    >
                        {{ c.abreviation }}
                    </Infobulle>
                    <span v-else class="mention block">
                        {{ c.abreviation }}
                    </span>

                    <!-- Le modificateur, en grand : c'est lui qu'on ajoute
                         au dé. Le score brut suit, en petit. -->
                    <span
                        class="block font-mono text-lg tabular-nums leading-tight text-stone-900 dark:text-stone-100"
                    >
                        {{ signe(c.modificateur) }}
                    </span>
                    <span
                        class="block font-mono text-[11px] tabular-nums leading-tight text-stone-400 dark:text-stone-500"
                    >
                        {{ c.valeur }}
                    </span>

                    <!-- La sauvegarde, détachée par un filet : c'est un
                         autre jet, pas une variante du premier. Le point
                         marque la maîtrise, comme pour les compétences. -->
                    <span
                        class="mt-1 block border-t border-parchemin-200 pt-0.5 font-mono text-[11px] tabular-nums dark:border-encre-700"
                        :class="
                            c.maitrisee
                                ? 'text-stone-700 dark:text-stone-300'
                                : 'text-stone-400 dark:text-stone-500'
                        "
                    >
                        <Infobulle
                            v-if="glose('sauvegarde')"
                            :titre="`Sauvegarde de ${c.libelle}`"
                            :texte="glose('sauvegarde').texte"
                            :source="glose('sauvegarde').section"
                        >
                            <span v-if="c.maitrisee" aria-label="maîtrisée"
                                >●</span
                            >
                            {{ signe(c.sauvegarde) }}
                        </Infobulle>
                        <template v-else>
                            <span v-if="c.maitrisee" aria-label="maîtrisée"
                                >●</span
                            >
                            {{ signe(c.sauvegarde) }}
                        </template>
                    </span>
                </div>
            </div>
        </SectionRepliable>

        <SectionRepliable
            v-if="aptitudes.length"
            titre="Aptitudes"
            cle="dnd-aptitudes"
        >
            <template #resume>
                <span class="text-stone-500 dark:text-stone-400">
                    {{ aptitudes.length }}
                </span>
            </template>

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
                    <!-- Une aptitude hors pack parle par la note du MJ,
                         comme un objet inventé. -->
                    <Infobulle
                        v-else-if="a.note"
                        :titre="a.nom"
                        :texte="a.note"
                    >
                        {{ a.nom }}
                    </Infobulle>
                    <template v-else>{{ a.nom }}</template>
                    <!-- Le choix fait à la création (type d'ennemi juré,
                         environnement) se lit sans survoler. -->
                    <span
                        v-if="a.note && notice(a.nom)"
                        class="text-xs text-stone-400 dark:text-stone-500"
                    >
                        · {{ a.note }}
                    </span>
                </li>
            </ul>
        </SectionRepliable>

        <!-- Le passé se lit entre les séances, pas en plein combat :
             replié par défaut. -->
        <SectionRepliable
            v-if="sheet.passe"
            titre="Passé"
            cle="dnd-passe"
            :replie-par-defaut="true"
        >
            <p class="whitespace-pre-line text-stone-700 dark:text-stone-300">
                {{ sheet.passe }}
            </p>
        </SectionRepliable>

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

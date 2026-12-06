<script setup>
import { computed } from 'vue';
import CroquisDeMelee from '@/Components/Jeu/CroquisDeMelee.vue';
import PlanDeCombat from '@/Components/Jeu/PlanDeCombat.vue';
import SectionRepliable from '@/Components/Jeu/SectionRepliable.vue';

/**
 * Tout le combat, dans une colonne à soi.
 *
 * Les mêmes informations existaient déjà, en bandeau au-dessus du fil. Le
 * bandeau a un défaut qu'aucune mise en forme ne corrige : il est en haut,
 * et le regard est en bas, sur la narration qui arrive et sur le champ de
 * saisie. Une table de trois heures l'a traversé sans le voir.
 *
 * Une colonne, elle, reste à hauteur d'œil pendant qu'on lit et pendant
 * qu'on écrit. C'est la même raison qui a mis la fiche à droite.
 *
 * Elle n'existe QUE pendant un combat : hors combat, pas une ligne, pas un
 * pixel de largeur pris au récit.
 */
const props = defineProps({
    combat: { type: Object, default: null },

    /** Le personnage de celui qui regarde, pour mesurer depuis lui. */
    monPersonnage: { type: String, default: null },
});

const adversaires = computed(() => props.combat?.adversaires ?? []);
const ordre = computed(() => props.combat?.ordre ?? []);

/**
 * Les PV tels que les personnages peuvent les VOIR.
 *
 * Un ennemi dont ils ignorent la vigueur n'a pas de barre : le MJ n'envoie
 * alors pas de maximum, et inventer une échelle reviendrait à révéler ce
 * qu'il a choisi de taire.
 */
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

/**
 * Debout d'abord, tombés à la fin.
 *
 * Un combat contre douze créatures a été joué en vraie partie : la liste
 * s'allonge, et ceux qui comptent encore sont ceux qui tiennent debout.
 * Les morts restent affichés, parce que savoir ce qui est tombé fait
 * partie de la lecture d'un combat, mais ils ne passent plus devant.
 */
const aTerre = (a) => a.pv != null && a.pv <= 0;

const ranges = computed(() =>
    [...adversaires.value].sort((a, b) => aTerre(a) - aTerre(b)),
);

const debout = computed(() => adversaires.value.filter((a) => !aTerre(a)));

/** Les engagements dessinables : un adversaire debout, une cible nommée. */
const melee = computed(() =>
    adversaires.value.filter((a) => !aTerre(a) && a.au_contact_de),
);

/** Qui m'a pris pour cible : la question qu'on se pose en premier. */
const surMoi = computed(() => {
    if (!props.monPersonnage) return [];

    return adversaires.value.filter(
        (a) => a.au_contact_de === props.monPersonnage,
    );
});
</script>

<template>
    <div class="police-panneau flex h-full flex-col">
        <!-- Le repli vit sur la LANGUETTE de bord, à mi-hauteur : un
             bouton d'en-tête se perd dès que la colonne défile. -->
        <header
            class="flex shrink-0 items-baseline gap-2 border-b border-parchemin-200 px-3 py-2 dark:border-encre-700"
        >
            <h2 class="mention">Combat</h2>

            <span
                v-if="debout.length"
                class="texte-fiche ml-auto text-stone-500 dark:text-stone-400"
            >
                {{ debout.length }}
                {{ debout.length > 1 ? 'adversaires' : 'adversaire' }}
            </span>
        </header>

        <!-- `defilement-discret` : la barre grise épaisse du système coupe
             la colonne en deux, comme elle coupait déjà le fil. -->
        <div
            class="defilement-discret min-h-0 flex-1 space-y-3 overflow-y-auto p-3"
        >
            <!-- Ce qui me concerne en premier. Dans une mêlée à douze, le
                 nom de ceux qui me frappent se perdait dans la liste. -->
            <p
                v-if="surMoi.length"
                class="texte-fiche rounded border border-red-200 bg-red-50 px-2 py-1.5 text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300"
            >
                <template v-if="surMoi.length === 1">
                    {{ surMoi[0].nom }} est à votre contact.
                </template>
                <template v-else>
                    {{ surMoi.length }} adversaires sont à votre contact : −{{
                        (surMoi.length - 1) * 2
                    }}
                    en Défense.
                </template>
            </p>

            <!-- L'initiative, en colonne et non en ligne : un ordre de
                 quatorze noms séparés par des chevrons ne se lit pas.

                 Repliable, comme tout le reste de la colonne : une mêlée
                 à douze donne trente lignes, et on n'en consulte que deux
                 à la fois. -->
            <SectionRepliable
                v-if="ordre.length"
                titre="Initiative"
                cle="combat-initiative"
            >
                <template #resume>
                    <span class="text-stone-500 dark:text-stone-400">
                        {{ ordre.length }}
                    </span>
                </template>
                <ol class="space-y-0.5">
                    <li
                        v-for="(nom, rang) in ordre"
                        :key="nom"
                        class="texte-fiche flex items-baseline gap-2"
                        :class="
                            nom === monPersonnage
                                ? 'font-medium text-stone-900 dark:text-stone-100'
                                : 'text-stone-600 dark:text-stone-400'
                        "
                    >
                        <span
                            class="w-4 shrink-0 text-right font-mono text-[11px] text-stone-400 dark:text-stone-500"
                        >
                            {{ rang + 1 }}
                        </span>
                        <span class="truncate">{{ nom }}</span>
                    </li>
                </ol>
            </SectionRepliable>

            <!-- Le croquis de la mêlée : qui frappe qui, dessiné depuis ce
                 que le serveur sait déjà. Pas un token de plus au MJ. -->
            <SectionRepliable
                v-if="melee.length"
                titre="Mêlée"
                cle="combat-croquis"
            >
                <template #resume>
                    <span class="text-stone-500 dark:text-stone-400">
                        {{ melee.length }}
                        {{ melee.length > 1 ? 'engagements' : 'engagement' }}
                    </span>
                </template>
                <CroquisDeMelee
                    :adversaires="adversaires"
                    :mon-personnage="monPersonnage"
                />
            </SectionRepliable>

            <SectionRepliable
                v-if="ranges.length"
                titre="Adversaires"
                cle="combat-adversaires"
            >
                <template #resume>
                    <span class="text-stone-500 dark:text-stone-400">
                        {{ debout.length }} debout
                    </span>
                </template>

                <ul class="space-y-2">
                    <li
                        v-for="adversaire in ranges"
                        :key="adversaire.nom"
                        :class="aTerre(adversaire) ? 'opacity-50' : ''"
                    >
                        <div
                            class="texte-fiche flex items-baseline justify-between gap-2"
                        >
                            <span
                                class="truncate text-stone-800 dark:text-stone-200"
                            >
                                {{ adversaire.nom }}
                            </span>

                            <!-- Les chiffres en entier, pas seulement une
                                 barre : « 18 / 22 » se dit à la table, une
                                 barre ne se dit pas. -->
                            <span
                                v-if="pourcentage(adversaire) !== null"
                                class="shrink-0 font-mono text-[11px] text-stone-500 dark:text-stone-400"
                            >
                                {{ adversaire.pv }}/{{ adversaire.pv_max }}
                            </span>
                            <span
                                v-else-if="adversaire.pv != null"
                                class="shrink-0 font-mono text-[11px] text-stone-500 dark:text-stone-400"
                            >
                                {{ adversaire.pv }} PV
                            </span>
                        </div>

                        <span
                            v-if="pourcentage(adversaire) !== null"
                            class="mt-1 block h-1.5 overflow-hidden rounded-full bg-stone-200 dark:bg-encre-700"
                            role="img"
                            :aria-label="`${adversaire.nom} : ${adversaire.pv} sur ${adversaire.pv_max} points de vie`"
                        >
                            <span
                                class="block h-full rounded-full transition-all"
                                :class="
                                    pourcentage(adversaire) <= 25
                                        ? 'bg-red-600'
                                        : 'bg-amber-600'
                                "
                                :style="{
                                    width: pourcentage(adversaire) + '%',
                                }"
                            ></span>
                        </span>

                        <p
                            v-if="adversaire.etat || adversaire.au_contact_de"
                            class="texte-fiche mt-0.5 flex flex-wrap items-baseline gap-x-2"
                        >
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
                        </p>
                    </li>
                </ul>
            </SectionRepliable>

            <!-- Le malus d'encerclement : la §4 le compte, et c'est
                 exactement le genre de règle qu'on oublie en pleine mêlée. -->
            <p
                v-for="cible in encercles"
                :key="cible.nom"
                class="texte-fiche text-red-700 dark:text-red-300"
            >
                {{ cible.nom }} est encerclé : −{{ cible.malus }} en Défense.
            </p>

            <!-- Le terrain. Tant que le MJ n'a pas posé de plan, on le dit
                 plutôt que de laisser un vide : la table saurait sinon
                 qu'il manque quelque chose sans savoir quoi. -->
            <SectionRepliable titre="Terrain" cle="combat-terrain">
                <template v-if="combat?.plan" #resume>
                    <span class="text-stone-500 dark:text-stone-400">
                        {{ combat.plan.largeur }}×{{ combat.plan.hauteur }}
                    </span>
                </template>

                <PlanDeCombat
                    v-if="combat?.plan"
                    :combat="combat"
                    :mon-personnage="monPersonnage"
                />
                <p
                    v-else
                    class="texte-fiche text-stone-400 dark:text-stone-500"
                >
                    Le maître du jeu n'a pas encore posé de terrain pour ce
                    combat.
                </p>
            </SectionRepliable>
        </div>
    </div>
</template>

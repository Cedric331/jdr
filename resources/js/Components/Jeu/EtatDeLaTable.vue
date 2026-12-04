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
                class="texte-fiche text-stone-600 dark:text-stone-400"
            >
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

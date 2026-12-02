<script setup>
/**
 * La suite : compagnons, troupes et montures (règles, section 21).
 *
 * Ce sont des PNJ simplifiés, mais ils vivent : ils encaissent, ils
 * désertent, ils meurent. Une liste muette ne suffirait pas, parce que ce
 * qu'on surveille chez un compagnon n'est pas son nom mais deux choses,
 * ses PV et sa Loyauté. Elles portent donc chacune leur barre, comme les
 * points de vie du personnage.
 *
 * Le panneau disparaît entièrement quand personne ne suit, et c'est le cas
 * le plus fréquent.
 */
defineProps({
    compagnons: { type: Array, default: () => [] },
});

/** Les six crans du document, du plus bas au plus haut. */
const CRANS = [
    'Ennemi juré',
    'Hostile',
    'Méfiant',
    'Neutre',
    'Amical',
    'Allié fidèle',
];

const rang = (loyaute) => Math.max(0, CRANS.indexOf(loyaute));

const GENRES = {
    compagnon: 'Compagnon',
    troupe: 'Troupe',
    monture: 'Monture',
};
</script>

<template>
    <section
        v-if="compagnons.length"
        class="border-t border-parchemin-200 pt-4 dark:border-encre-700"
    >
        <h4 class="mention">Votre suite</h4>

        <ul class="mt-2 space-y-3">
            <li v-for="c in compagnons" :key="c.id">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="text-stone-800 dark:text-stone-200">
                        {{ c.nom }}
                        <span
                            v-if="c.nombre"
                            class="text-stone-400 dark:text-stone-500"
                        >
                            ×{{ c.nombre }}
                        </span>
                    </span>
                    <span class="mention">
                        {{ GENRES[c.genre] ?? c.genre }}
                    </span>
                </div>

                <!-- Les points de vie, comme pour un personnage : c'est le
                     chiffre qu'on regarde pendant un combat. -->
                <div class="mt-1 flex items-baseline justify-between gap-2">
                    <span class="text-xs text-stone-500 dark:text-stone-400">
                        PV {{ c.pv }}/{{ c.pvMax }} · valeur
                        {{ c.valeurCombat }}
                    </span>
                    <span
                        v-if="c.proprietaire"
                        class="text-xs text-stone-400 dark:text-stone-500"
                    >
                        à {{ c.proprietaire }}
                    </span>
                </div>

                <div
                    class="mt-1 h-1 w-full overflow-hidden rounded-full bg-parchemin-200 dark:bg-encre-700"
                >
                    <div
                        class="h-full rounded-full bg-emerald-600 transition-all"
                        :style="{
                            width: `${Math.max(0, (c.pv / Math.max(1, c.pvMax)) * 100)}%`,
                        }"
                    ></div>
                </div>

                <!-- La Loyauté. Rouge dès « Hostile », parce que c'est le
                     cran où la troupe déserte ou se retourne : l'hôte doit
                     le voir venir, pas le découvrir. -->
                <div class="mt-1.5 flex items-baseline justify-between gap-2">
                    <span
                        class="text-xs"
                        :class="
                            c.aRompu
                                ? 'font-medium text-cire-600 dark:text-cire-400'
                                : 'text-stone-500 dark:text-stone-400'
                        "
                    >
                        {{ c.loyaute }}
                    </span>
                    <span
                        v-if="c.aRompu"
                        class="text-xs text-cire-600 dark:text-cire-400"
                    >
                        peut déserter
                    </span>
                </div>

                <div
                    class="mt-0.5 flex gap-0.5"
                    :aria-label="`Loyauté : ${c.loyaute}`"
                >
                    <span
                        v-for="i in 6"
                        :key="i"
                        class="h-1 flex-1 rounded-full"
                        :class="
                            i - 1 <= rang(c.loyaute)
                                ? c.aRompu
                                    ? 'bg-cire-500'
                                    : 'bg-laiton-400'
                                : 'bg-parchemin-200 dark:bg-encre-700'
                        "
                    ></span>
                </div>

                <p
                    v-if="c.note"
                    class="mt-1 text-xs italic text-stone-500 dark:text-stone-500"
                >
                    {{ c.note }}
                </p>
            </li>
        </ul>
    </section>
</template>

<script setup>
import { computed } from 'vue';

/**
 * Une jauge : points de vie, charge portée, barre d'âme.
 *
 * Elle existe parce que ces trois-là disent la même chose de trois façons
 * identiques, et que chaque jeu en aura les siennes : D&D comptera des
 * emplacements de sorts et des dés de vie là où la Terre du Milieu compte
 * des emplacements de sac.
 *
 * Le `role="img"` et le libellé ne sont pas décoratifs : une barre sans
 * eux est un rectangle muet pour un lecteur d'écran, alors qu'elle porte
 * un chiffre qui décide d'un malus.
 */
const props = defineProps({
    /** De 0 à 100. Borné ici : une valeur hors bornes déborderait. */
    pourcentage: { type: Number, required: true },
    /** Classes Tailwind du remplissage. */
    couleur: { type: String, default: 'bg-emerald-600' },
    /** Classes Tailwind du fond. */
    fond: {
        type: String,
        default: 'bg-stone-200 dark:bg-encre-700',
    },
    /** `h-2` pour les points de vie, `h-1.5` pour les jauges secondaires. */
    hauteur: { type: String, default: 'h-1.5' },
    /** Ce que la barre dit, pour qui ne la voit pas. */
    libelle: { type: String, default: null },
});

const largeur = computed(
    () => Math.max(0, Math.min(100, props.pourcentage)) + '%',
);
</script>

<template>
    <div
        class="overflow-hidden rounded-full"
        :class="[hauteur, fond]"
        :role="libelle ? 'img' : null"
        :aria-label="libelle"
    >
        <div
            class="h-full rounded-full transition-all"
            :class="couleur"
            :style="{ width: largeur }"
        ></div>
    </div>
</template>

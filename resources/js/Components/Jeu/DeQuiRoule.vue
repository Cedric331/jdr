<script setup>
import De from '@/Components/Jeu/De.vue';

/**
 * Le d20 qui roule tant que le maître du jeu travaille.
 *
 * Le signe d'attente du projet. Un dé plutôt qu'un cercle parce qu'ici on
 * attend un jet, pas un téléchargement, et parce qu'un cercle qui tourne est
 * le signe universel d'une page qui rame, ce que nous ne voulons justement
 * pas dire.
 *
 * Il n'ajoute que le mouvement et le ton : le dessin vient de `De`, et c'est
 * le même partout, du fil de jeu à la marque du site.
 */
defineProps({
    /**
     * Immobile et rouge : le travail s'est arrêté. La forme ne change pas,
     * seul son état, pour que l'œil n'ait pas à chercher ailleurs.
     */
    arrete: { type: Boolean, default: false },
});
</script>

<template>
    <De
        class="shrink-0"
        :class="
            arrete
                ? 'text-cire-500 dark:text-cire-400'
                : 'animate-roule text-amber-600 motion-reduce:animate-pulse-slow dark:text-amber-500'
        "
    />
</template>

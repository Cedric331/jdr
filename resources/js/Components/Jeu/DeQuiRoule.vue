<script setup>
/**
 * Un d20 qui roule tant que le maître du jeu travaille.
 *
 * Le signe d'attente du projet, et il est dessiné une seule fois : le fil,
 * le bandeau de tour et la création de fiche montrent le même objet, donc
 * l'œil apprend une forme et la reconnaît partout.
 *
 * Un dé plutôt qu'un cercle parce qu'ici on attend un jet, pas un
 * téléchargement. Et parce qu'un cercle qui tourne est le signe universel
 * d'une page qui rame, ce que nous ne voulons justement pas dire.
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
    <svg
        class="shrink-0"
        :class="
            arrete
                ? 'text-rose-600 dark:text-rose-400'
                : 'animate-roule text-amber-600 motion-reduce:animate-pulse-slow dark:text-amber-500'
        "
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.4"
        stroke-linejoin="round"
        stroke-linecap="round"
        aria-hidden="true"
    >
        <!-- La silhouette de l'icosaèdre : le contour, la facette du
             dessus, et les trois arêtes qui descendent vers les sommets. -->
        <path d="M12 1.8 21 7v10l-9 5.2L3 17V7z" />
        <path d="M12 6.4l5.6 9.2H6.4z" />
        <path d="M12 6.4V1.8M17.6 15.6 21 17M6.4 15.6 3 17" />
    </svg>
</template>

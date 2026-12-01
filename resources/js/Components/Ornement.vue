<script setup>
/**
 * Le filet d'un document imprimé : un trait, un losange, un trait.
 *
 * Il sépare sans crier. Une bordure pleine coupe la page en deux blocs qui
 * s'ignorent ; un filet dit « la suite appartient encore à la même feuille ».
 * C'est la différence entre une interface empilée et un document.
 *
 * Dessiné en SVG et non en caractères : un losange typographique change de
 * forme et de hauteur d'une pile de polices à l'autre, et la nôtre dépend
 * du système de chaque joueur.
 */
defineProps({
    /** Resserré, pour l'intérieur d'une carte. */
    court: { type: Boolean, default: false },
});
</script>

<template>
    <div
        class="flex items-center gap-3 text-laiton-400 dark:text-laiton-600"
        :class="court ? 'my-3' : 'my-5'"
        aria-hidden="true"
    >
        <span
            class="h-px flex-1 bg-gradient-to-r from-transparent to-current opacity-70"
        ></span>

        <svg
            class="h-2 w-5 shrink-0"
            viewBox="0 0 20 8"
            fill="none"
            stroke="currentColor"
            stroke-width="1"
        >
            <path d="M10 1.2 13 4l-3 2.8L7 4z" />
            <path d="M0.5 4h5M14.5 4h5" stroke-linecap="round" />
        </svg>

        <span
            class="h-px flex-1 bg-gradient-to-l from-transparent to-current opacity-70"
        ></span>
    </div>
</template>

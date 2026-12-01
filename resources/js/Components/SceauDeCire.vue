<script setup>
/**
 * Le cachet de cire, posé en tête des décisions qui ne se défont pas.
 *
 * Une icône d'avertissement triangulaire est le vocabulaire d'un système
 * d'exploitation : elle dit « erreur ». Ici il n'y a pas d'erreur, il y a un
 * engagement. Un sceau dit la même gravité dans la langue du jeu, et cette
 * langue est tout ce qui sépare notre fenêtre de celle de Windows.
 *
 * Deux figures seulement, et la différence est de nature : la cire scelle ce
 * qui est irréversible, le dé ouvre ce qui est en cours. Une troisième
 * affaiblirait les deux.
 */
defineProps({
    /** Le dé du MJ plutôt que la cire : on engage, on ne détruit pas. */
    neutre: { type: Boolean, default: false },
});
</script>

<template>
    <svg
        class="h-14 w-14"
        :class="
            neutre
                ? 'text-laiton-500 dark:text-laiton-400'
                : 'text-cire-500 dark:text-cire-400'
        "
        viewBox="0 0 56 56"
        fill="none"
        aria-hidden="true"
    >
        <!-- La galette de cire : un disque volontairement irrégulier, parce
             qu'une cire parfaitement ronde n'a jamais été pressée. -->
        <path
            d="M28 4.5c6.2-1.6 11 2.4 15.4 5.6 4.4 3.2 8.4 6.8 8.4 13.1 0 6.3-2.1 10.6-4.6 15.4-2.5 4.8-7.4 8.2-13.6 9.1-6.2.9-12.3 1.4-17.3-2.1-5-3.5-8.6-8.4-9.6-14.6-1-6.2.4-12.6 4.3-17.3C14.9 8 21.8 6.1 28 4.5z"
            fill="currentColor"
            opacity="0.12"
        />
        <path
            d="M28 4.5c6.2-1.6 11 2.4 15.4 5.6 4.4 3.2 8.4 6.8 8.4 13.1 0 6.3-2.1 10.6-4.6 15.4-2.5 4.8-7.4 8.2-13.6 9.1-6.2.9-12.3 1.4-17.3-2.1-5-3.5-8.6-8.4-9.6-14.6-1-6.2.4-12.6 4.3-17.3C14.9 8 21.8 6.1 28 4.5z"
            stroke="currentColor"
            stroke-width="1.6"
        />

        <!-- L'empreinte, en creux : un anneau et la marque frappée. -->
        <circle
            cx="27.5"
            cy="26"
            r="13.5"
            stroke="currentColor"
            stroke-width="1"
            opacity="0.65"
        />

        <g
            v-if="neutre"
            stroke="currentColor"
            stroke-width="1.5"
            stroke-linejoin="round"
        >
            <path d="M27.5 15.5 37 21v11l-9.5 5.5L18 32V21z" />
            <path d="M27.5 20.3l5.6 9.2H21.9z" />
        </g>

        <g v-else stroke="currentColor" stroke-width="1.5">
            <!-- Une rune simple : deux jambages et une barre. Elle ne veut
                 rien dire, et c'est voulu. Un vrai alphabet enfermerait le
                 jeu dans un univers, alors que les règles n'en imposent
                 aucun. -->
            <path
                d="M22 19v14M33 19v14M22 26l11-7"
                stroke-linecap="round"
                stroke-linejoin="round"
            />
        </g>

        <!-- La coulure, qui dit que la cire a été chaude. -->
        <path
            d="M44 38c2.6 2.2 4.6 5 5 8.4.2 1.7-1 3.1-2.6 3.1-1.7 0-2.9-1.5-2.6-3.1.4-2.3 1-4.6.2-8.4z"
            fill="currentColor"
            opacity="0.5"
        />
    </svg>
</template>

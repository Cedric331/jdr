<script setup>
/**
 * Un tronçon de la route du voyage : le fil qui fait de l'accueil UN SEUL
 * dessin, de la tour du héros à la porte de l'auberge.
 *
 * Chaque section porte son tronçon, étiré sur toute sa boîte
 * (`preserveAspectRatio="none"`), et la continuité est un contrat de
 * coordonnées : le x de sortie d'une section (y=100) est le x d'entrée de
 * la suivante (y=0), en pourcentage, donc les raccords tombent juste à
 * toutes les largeurs. `vector-effect` garde le point net malgré
 * l'étirement ; l'espacement des points respire un peu avec la pente, et
 * c'est tant mieux, une route tracée au compas ne mène nulle part.
 */
defineProps({
    /** Le tracé, dans un repère 0-100 × 0-100 de la section. */
    trace: { type: String, required: true },
});
</script>

<template>
    <svg
        class="pointer-events-none absolute inset-0 h-full w-full"
        viewBox="0 0 100 100"
        preserveAspectRatio="none"
        fill="none"
        aria-hidden="true"
    >
        <!-- Avec `non-scaling-stroke`, le motif de tirets se mesure en
             pixels d'écran : 0.01 et 9 font une piste de points, pas un
             trait plein. -->
        <path
            :d="trace"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-dasharray="0.01 9"
            vector-effect="non-scaling-stroke"
        />
    </svg>
</template>

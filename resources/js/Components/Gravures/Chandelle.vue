<script setup>
/**
 * La chandelle, gravure de frontispice de l'accueil.
 *
 * Même grammaire que toutes les gravures du Seuil : un trait régulier,
 * aucun aplat, le laiton pour seule couleur. Rien n'est téléchargé, le
 * dessin vit dans la page, conformément à la règle du projet sur les
 * ressources distantes.
 *
 * La flamme vacille et c'est le seul mouvement : une gravure qui bouge de
 * partout redevient un dessin animé. `motion-reduce` éteint la flamme.
 */
defineProps({
    /** La flamme immobile, pour les contextes où rien ne doit bouger. */
    immobile: { type: Boolean, default: false },
});
</script>

<template>
    <svg
        viewBox="0 0 120 180"
        fill="none"
        stroke="currentColor"
        stroke-width="2.2"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <!-- L'origine de la transformation est la base de la flamme : elle
             danse sur la mèche, elle ne tourne pas sur elle-même. -->
        <g
            :class="immobile ? '' : 'motion-safe:animate-vacille'"
            style="transform-origin: 50% 44%"
        >
            <path
                d="M60 18 C70 34 75 44 75 56 C75 70 68 79 60 79 C52 79 45 70 45 56 C45 44 50 34 60 18Z"
            />
            <path
                d="M60 42 C64 49 66 54 66 59 C66 66 63 70 60 70 C57 70 54 66 54 59 C54 54 56 49 60 42Z"
                stroke-width="1.5"
            />
        </g>

        <!-- La mèche, puis le corps : une coulure à gauche, deux filets de
             hachure pour la matière. -->
        <path d="M60 79v8" stroke-width="1.5" />
        <path d="M49 87h22v44c0 3 2 4 2 7H47c0-3 2-4 2-7z" />
        <path d="M49 96c-3 4-6 4-6 9s4 6 6 4" stroke-width="1.5" />
        <path d="M55 92v38M65 95v30" stroke-width="0.9" opacity="0.55" />

        <!-- Le bougeoir. -->
        <path d="M38 138h44l6 10H32z" />
        <path d="M28 158c0-6 14-10 32-10s32 4 32 10" stroke-width="1.8" />
    </svg>
</template>

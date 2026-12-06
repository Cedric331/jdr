<script setup>
/**
 * La marque de la maison : le d20 au trait.
 *
 * Il était redessiné à l'identique dans trois fichiers (accueil, barre de
 * navigation, entrée des invités) : trois occasions de diverger d'un
 * demi-pixel sans que personne ne le voie. La taille et la couleur restent
 * à l'appelant, par les classes ; le dessin, lui, n'existe qu'ici.
 */
defineProps({
    /** Trait plus fin pour les grandes tailles, où 1.2 devient épais. */
    finesse: { type: [String, Number], default: 1.2 },
});
</script>

<template>
    <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        :stroke-width="finesse"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <path d="M12 1.8 21 7v10l-9 5.2L3 17V7z" />
        <path d="M12 6.4l5.6 9.2H6.4z" />
        <path d="M12 6.4V1.8M17.6 15.6 21 17M6.4 15.6 3 17" />
    </svg>
</template>

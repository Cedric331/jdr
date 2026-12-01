<script setup>
/**
 * Le d20, dessiné une seule fois pour toute l'application.
 *
 * Il prend la couleur de son parent (`currentColor`) et ne décide de rien
 * d'autre : l'animation, la taille et le ton appartiennent à qui l'emploie.
 * C'est ce qui permet au même objet d'être le signe d'attente, la marque du
 * site et la vignette d'un jet sans se dédoubler en trois dessins qui
 * finiraient par diverger.
 *
 * Un émoji aurait coûté moins cher à écrire et nous aurait échappé : sa
 * forme, sa couleur et sa taille dépendent du système de chaque joueur, et
 * il porte partout l'air d'une messagerie.
 */
</script>

<template>
    <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.4"
        stroke-linejoin="round"
        stroke-linecap="round"
        aria-hidden="true"
    >
        <!-- Le contour de l'icosaèdre, la facette du dessus, et les trois
             arêtes qui descendent vers les sommets. -->
        <path d="M12 1.8 21 7v10l-9 5.2L3 17V7z" />
        <path d="M12 6.4l5.6 9.2H6.4z" />
        <path d="M12 6.4V1.8M17.6 15.6 21 17M6.4 15.6 3 17" />
    </svg>
</template>

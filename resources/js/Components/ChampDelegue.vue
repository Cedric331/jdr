<script setup>
/**
 * « Celui-là, c'est le MJ qui le choisira. »
 *
 * La modale d'envoi dit déjà ce qui manque, et elle le dit bien : une
 * liste lisible, en une phrase. Mais elle disparaît, et le joueur se
 * retrouve devant un formulaire de vingt champs sans savoir lesquels
 * étaient nommés. La marque vit donc AUSSI sur le champ, et c'est là
 * qu'elle sert (demande de Cédric, 8 décembre 2026).
 *
 * Elle ne paraît qu'après une tentative d'envoi : avant, tout est vide
 * par construction, et pointer vingt champs dès l'ouverture ferait un
 * formulaire en alerte permanente.
 */
defineProps({
    /** Le libellé du champ, au masculin ou au féminin selon le mot. */
    accord: { type: String, default: 'Ce choix' },
});
</script>

<template>
    <p
        class="mt-1 flex items-center gap-1.5 text-xs text-laiton-600 dark:text-laiton-400"
        role="status"
    >
        <svg
            class="h-3.5 w-3.5 shrink-0"
            viewBox="0 0 20 20"
            fill="none"
            stroke="currentColor"
            stroke-width="1.6"
            stroke-linecap="round"
            aria-hidden="true"
        >
            <circle cx="10" cy="10" r="7.5" />
            <path d="M10 6.5v4M10 13.5v.01" />
        </svg>
        {{ accord }} sera laissé au maître du jeu.
    </p>
</template>

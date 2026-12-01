<script setup>
/**
 * L'étiquette d'un champ, dans la langue d'une feuille de personnage.
 *
 * Petites capitales espacées plutôt qu'une ligne de texte ordinaire : sur une
 * fiche imprimée, le nom d'un champ ne se lit pas, il se repère. Il doit
 * nommer sans jamais voler l'attention à ce que le joueur écrit.
 */
defineProps({
    value: {
        type: String,
    },
});
</script>

<template>
    <label class="mention block">
        <span v-if="value">{{ value }}</span>
        <span v-else><slot /></span>
    </label>
</template>

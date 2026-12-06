<script setup>
/**
 * Le récit du maître du jeu.
 *
 * Deux régimes dans un même paragraphe : ce que le narrateur décrit, et ce
 * qu'un personnage dit. Les répliques passent en italique sous un lavis de
 * laiton pâle (`.replique-du-mj`), ce qui les détache sans les sortir de la
 * phrase qui les introduit : « Bonjour », dit l'aubergiste. se lit d'un
 * trait, et couper après la réplique laisserait une virgule orpheline en
 * tête de ligne. L'italique seul ne suffisait pas, constat de Cédric sur
 * une vraie ouverture.
 *
 * Le découpage vient du SERVEUR, du même service qui dirige la voix. Rien
 * n'est décidé ici : sans cela, on finirait par entendre une réplique là où
 * on n'en voit pas.
 */
defineProps({
    texte: { type: String, required: true },

    /**
     * Les parties du récit, ou `null` pendant que le MJ écrit.
     *
     * La narration diffusée au fil de l'écriture n'est pas encore découpée,
     * et c'est sans importance : elle dure quelques secondes, et un texte
     * en train de s'écrire ne se relit pas.
     */
    segments: { type: Array, default: null },

    /**
     * La lettrine du conteur : réservée à l'ouverture d'une scène. Posée
     * partout, elle deviendrait un tic au lieu d'un seuil.
     */
    lettrine: { type: Boolean, default: false },
});
</script>

<template>
    <p
        class="texte-recit whitespace-pre-wrap text-stone-800 dark:text-stone-200"
        :class="{ lettrine }"
    >
        <template v-if="segments?.length">
            <template v-for="(part, i) in segments" :key="i">
                <em v-if="part.dialogue" class="replique-du-mj">{{
                    part.texte
                }}</em><template v-else>{{ part.texte }}</template>
            </template>
        </template>
        <template v-else>{{ texte }}</template>

        <slot />
    </p>
</template>

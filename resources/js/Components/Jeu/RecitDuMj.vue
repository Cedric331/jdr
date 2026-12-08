<script setup>
import { computed } from 'vue';

/**
 * Le récit du maître du jeu.
 *
 * Deux régimes dans un même message : ce que le narrateur décrit, et ce
 * qu'un personnage dit. Une réplique SEULE SUR SA LIGNE vit en bloc, en
 * italique, à la taille et à la couleur du récit, avec une ligne d'air de
 * chaque côté : décision de Cédric (7 décembre 2026), qui a rejeté le lavis
 * de fond essayé d'abord, trop lourd pour un texte qu'on lit deux heures.
 * Une réplique ENCHÂSSÉE dans une phrase reste dans le fil du texte, en
 * italique sans marge : la détacher laissait son incise orpheline,
 * commençant par une virgule (bug du 8 décembre 2026).
 *
 * Le découpage vient du SERVEUR, du même service qui dirige la voix, et le
 * drapeau `seule` aussi. Rien n'est décidé ici : sans cela, on finirait par
 * entendre une réplique là où on n'en voit pas.
 */
const props = defineProps({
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

/**
 * Les sauts de ligne qui BORDENT une réplique en bloc sont retirés de
 * l'affichage : c'est la mise en page qui fait la ligne d'air, et la garder
 * en plus des sauts écrits par le MJ doublerait l'espace quand il met déjà
 * la réplique dans son propre paragraphe. Autour d'une réplique ENCHÂSSÉE,
 * rien n'est rogné : retirer l'espace collerait « Il se pencha : » à son
 * guillemet ouvrant. Le texte lui-même n'est jamais réécrit, on ne touche
 * qu'au blanc de bordure.
 */
const affiches = computed(() => {
    if (!props.segments?.length) return null;

    return props.segments.map((part, i) => {
        let texte = part.texte;

        if (!part.dialogue) {
            if (
                props.segments[i + 1]?.dialogue &&
                props.segments[i + 1]?.seule
            ) {
                texte = texte.replace(/\s+$/, '');
            }
            if (
                props.segments[i - 1]?.dialogue &&
                props.segments[i - 1]?.seule
            ) {
                texte = texte.replace(/^\s+/, '');
            }
        }

        return { ...part, texte };
    });
});
</script>

<template>
    <p
        class="texte-recit whitespace-pre-wrap text-stone-800 dark:text-stone-200"
        :class="{ lettrine }"
    >
        <template v-if="affiches">
            <template v-for="(part, i) in affiches" :key="i">
                <em
                    v-if="part.dialogue"
                    :class="part.seule ? 'replique-du-mj' : 'replique-en-ligne'"
                    >{{ part.texte }}</em><template v-else>{{
                    part.texte
                }}</template>
            </template>
        </template>
        <template v-else>{{ texte }}</template>

        <slot />
    </p>
</template>

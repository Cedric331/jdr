<script setup>
import Logo from '@/Components/Logo.vue';

/**
 * L'emblème d'un monde, au même trait que toutes les gravures.
 *
 * Chaque système de jeu a sa figure : un anneau au pied des montagnes pour
 * la Terre du Milieu, le d20 pour D&D. Un système inconnu reçoit le d20,
 * la marque de la maison : un registre qui accueille un troisième jeu ne
 * doit pas afficher un trou en attendant son dessin.
 */
const props = defineProps({
    systeme: { type: String, default: '' },
});
</script>

<template>
    <svg
        v-if="props.systeme === 'terre-du-milieu'"
        viewBox="0 0 170 120"
        fill="none"
        stroke="currentColor"
        stroke-width="8"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <path d="M10 104 44 48l24 34 20-52 28 74M118 56l18-22 24 70" />
        <circle cx="85" cy="84" r="13" stroke-width="7" />
    </svg>

    <Logo v-else finesse="1.1" />
</template>

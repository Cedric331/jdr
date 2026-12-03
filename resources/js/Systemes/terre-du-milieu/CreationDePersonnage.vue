<script setup>
/**
 * La création d'un personnage de la Terre du Milieu.
 *
 * Les sept questions de la section 2.1, les deux talents, l'âge borné par
 * le peuple, et le tirage des six d20 montré en entier. Rien de tout cela
 * n'a de sens dans un autre jeu : c'est pour cela que cet écran appartient
 * au jeu et non à la page, qui n'en garde que le cadre.
 *
 * Chaque moment de la création vit dans son composant, sous Creation/ :
 * cet écran ne décide que de QUI s'affiche QUAND, au fil de l'état.
 */
import DialogueAvecLeMj from './Creation/DialogueAvecLeMj.vue';
import FicheProposee from './Creation/FicheProposee.vue';
import MjAuTravail from './Creation/MjAuTravail.vue';
import Questionnaire from './Creation/Questionnaire.vue';
import TirageFige from './Creation/TirageFige.vue';
import { router } from '@inertiajs/vue3';
import { computed, onUnmounted, watch } from 'vue';

const props = defineProps({
    partie: Object,
    personnage: Object,
    retouchesRestantes: Number,
    choix: Object,
    enAttente: Array,
});

const etat = computed(() => props.personnage?.etat ?? null);
const echanges = computed(() => props.personnage?.echanges ?? []);

/**
 * Tant que le MJ travaille, on redemande la page.
 *
 * Un simple rafraîchissement suffit : la génération dure quelques secondes
 * et ne concerne qu'un joueur. Ouvrir une connexion temps réel pour cela
 * serait disproportionné.
 */
let minuteur = null;

const surveiller = () => {
    clearInterval(minuteur);

    if (etat.value !== 'en_attente') return;

    minuteur = setInterval(() => {
        router.reload({
            only: ['personnage', 'retouchesRestantes', 'enAttente'],
        });
    }, 3000);
};

watch(etat, surveiller, { immediate: true });
onUnmounted(() => clearInterval(minuteur));
</script>

<template>
    <!-- Le formulaire ne reste que tant que rien n'est lancé :
         dès la soumission, il cède la place à l'attente. -->
    <Questionnaire
        v-if="etat === null || etat === 'echec'"
        :partie="partie"
        :personnage="personnage"
        :choix="choix"
        :etat="etat"
    />

    <TirageFige
        v-if="
            etat !== null &&
            etat !== 'echec' &&
            personnage?.tirage?.valeurs?.length
        "
        :tirage="personnage.tirage"
    />

    <MjAuTravail v-if="etat === 'en_attente'" />

    <DialogueAvecLeMj v-if="echanges.length" :echanges="echanges" />

    <FicheProposee
        v-if="etat === 'prete' && personnage?.fiche"
        :partie="partie"
        :personnage="personnage"
        :retouches-restantes="retouchesRestantes"
    />

    <!-- Qui manque encore à l'appel. -->
    <p
        v-if="enAttente.length"
        class="text-sm text-stone-500 dark:text-stone-400"
    >
        En attente de fiche :
        <span class="text-stone-700 dark:text-stone-300">{{
            enAttente.join(', ')
        }}</span>
    </p>
</template>

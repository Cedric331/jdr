<script setup>
import { computed } from 'vue';

/**
 * Qui a joué, qui se fait attendre.
 *
 * Le tour se résout quand TOUT LE MONDE a validé, et l'information
 * n'apparaissait qu'après avoir validé soi-même : « on attend encore
 * Marc ». Avant cela, personne ne savait s'il était le dernier à faire
 * patienter la table, ce qui est exactement le moment où il faudrait le
 * savoir, et le point de confusion n°1 de l'interface.
 *
 * Une ligne, pas un panneau : à trois joueurs elle tient sur une ligne, et
 * elle vit au-dessus du champ de saisie, là où le regard est déjà.
 */
const props = defineProps({
    /** Chaque participant du tour, avec son état. */
    table: { type: Array, default: () => [] },

    /** Moi, pour me reconnaître dans la liste. */
    moi: { type: Number, default: null },
});

const aJoue = (j) => j.statut === 'valide' || j.statut === 'passe';

const restants = computed(() => props.table.filter((j) => !aJoue(j)).length);
</script>

<template>
    <div
        v-if="table.length > 1"
        class="texte-fiche flex flex-wrap items-center gap-x-3 gap-y-1"
    >
        <span class="mention">
            {{ table.length - restants }}/{{ table.length }}
        </span>

        <span
            v-for="joueur in table"
            :key="joueur.id"
            class="inline-flex items-center gap-1"
            :class="
                aJoue(joueur)
                    ? 'text-stone-400 dark:text-stone-500'
                    : 'text-stone-700 dark:text-stone-300'
            "
            :title="
                aJoue(joueur) ? 'A validé son tour' : 'On attend son action'
            "
        >
            <!-- Un point plein pour qui a joué, creux pour qui se fait
                 attendre : la FORME porte l'information, pas la seule
                 couleur, qui exclurait une partie de la table. -->
            <span
                class="inline-block h-1.5 w-1.5 rounded-full"
                :class="
                    aJoue(joueur)
                        ? 'bg-stone-400 dark:bg-stone-600'
                        : 'border border-laiton-500 dark:border-laiton-400'
                "
                aria-hidden="true"
            ></span>

            <span :class="joueur.id === moi ? 'font-medium' : ''">
                {{ joueur.id === moi ? 'Vous' : joueur.nom }}
            </span>
        </span>
    </div>
</template>

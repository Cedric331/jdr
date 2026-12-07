<script setup>
import { computed, inject } from 'vue';
import DeQuiRoule from '@/Components/Jeu/DeQuiRoule.vue';

const props = defineProps({
    texte: { type: String, required: true },
    cle: { type: [String, Number], required: true },
});

/**
 * La voix est fournie par la salle : un seul moteur de synthèse pour tout
 * le fil, sinon deux messages pourraient parler en même temps.
 */
const voix = inject('voix', null);

const actif = computed(
    () => voix?.cleEnCours.value === props.cle && voix?.enLecture.value,
);

/** Le serveur fabrique encore le son de CE passage. */
const prepare = computed(() => actif.value && voix?.enPreparation.value);

const libelle = computed(() => {
    if (!actif.value) return 'Écouter ce passage';
    if (prepare.value) return 'Le son se prépare';

    return voix.enPause.value ? 'Reprendre la lecture' : 'Arrêter la lecture';
});

/**
 * La synthèse part AVANT le clic.
 *
 * Le serveur fabrique l'audio à la demande : sans cela, le premier clic
 * s'ouvrait sur plusieurs secondes de silence. Survoler ou atteindre le
 * bouton au clavier révèle l'intention, donc on ne synthétise pas pour
 * rien, ce qui compte : la voix est la seule dépense facturée au caractère.
 */
const preparer = () => voix?.prechauffer?.(props.cle);
</script>

<template>
    <!-- Pas de marge propre : le bouton vit desormais dans la barre
         d'actions du recit, aux cotes de « Copier » et « Replier ».
         C'est l'appelant qui pose l'espacement. -->
    <div v-if="voix?.supportee.value" class="flex items-center gap-2">
        <button
            type="button"
            class="action-du-recit"
            :class="actif ? 'text-laiton-600 dark:text-laiton-400' : ''"
            :aria-label="libelle"
            :title="libelle"
            @pointerenter="preparer"
            @focus="preparer"
            @click="voix.basculerLecture(texte, cle)"
        >
            <!-- Le dé pendant la fabrication du son : le même signe
                 d'attente que partout ailleurs, plutôt qu'un bouton qui
                 ne répond pas. -->
            <DeQuiRoule v-if="prepare" class="h-3.5 w-3.5" />

            <!-- Haut-parleur : muet au repos, avec ses ondes à la lecture. -->
            <svg
                v-else
                class="h-3.5 w-3.5"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.7"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M11 5 6 9H3v6h3l5 4V5z" />
                <template v-if="actif">
                    <path d="M15.5 8.5a5 5 0 0 1 0 7" />
                    <path d="M18.5 5.5a9 9 0 0 1 0 13" />
                </template>
                <template v-else>
                    <path d="M15.5 9.5a4 4 0 0 1 0 5" />
                </template>
            </svg>

            <span :class="actif ? '' : 'sr-only sm:not-sr-only'">
                {{
                    prepare ? 'Préparation…' : actif ? 'En lecture' : 'Écouter'
                }}
            </span>
        </button>

        <!-- Pause : n'apparaît que pendant la lecture de CE message. -->
        <button
            v-if="actif"
            type="button"
            class="action-du-recit text-laiton-600 dark:text-laiton-400"
            :aria-label="voix.enPause.value ? 'Reprendre' : 'Mettre en pause'"
            @click="voix.basculerPause()"
        >
            <svg
                class="h-3.5 w-3.5"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                aria-hidden="true"
            >
                <template v-if="voix.enPause.value">
                    <path d="M8 5.5v13l10-6.5z" stroke-linejoin="round" />
                </template>
                <template v-else>
                    <path d="M9 5.5v13M15 5.5v13" />
                </template>
            </svg>
            {{ voix.enPause.value ? 'Reprendre' : 'Pause' }}
        </button>
    </div>
</template>

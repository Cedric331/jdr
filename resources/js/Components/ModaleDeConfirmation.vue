<script setup>
import { nextTick, ref, watch } from 'vue';
import Ornement from '@/Components/Ornement.vue';
import SceauDeCire from '@/Components/SceauDeCire.vue';

/**
 * La fenêtre de confirmation du jeu.
 *
 * Elle remplace `window.confirm`, et doit en garder les trois vertus : on ne
 * peut pas l'ignorer, elle répond par oui ou par non, et `Échap` veut dire
 * non. Le reste, le nom de domaine en gras, les boutons du système et la
 * typographie du navigateur, était du décor imposé qui n'a rien à faire à
 * une table de jeu.
 *
 * Le refus est toujours la sortie par défaut : c'est `Annuler` qui reçoit le
 * focus, pas l'action. Sur une suppression, mettre le focus sur le bouton
 * rouge suffit à la déclencher d'une frappe d'`Entrée` restée en l'air.
 */
const props = defineProps({
    ouverte: { type: Boolean, default: false },

    /** La question, telle qu'on la poserait à voix haute. */
    titre: { type: String, default: '' },

    /** Ce qui va se passer, en une phrase. */
    texte: { type: String, default: '' },

    /** Ce qui survit, ou ce qu'il faut savoir avant de trancher. */
    detail: { type: String, default: '' },

    /** Le libellé du bouton d'action. Un verbe, jamais « OK ». */
    action: { type: String, default: 'Confirmer' },

    /** Irréversible : la cire, et le rouge. */
    danger: { type: Boolean, default: false },
});

const emit = defineEmits(['repondre']);

const boutonAnnuler = ref(null);

watch(
    () => props.ouverte,
    async (ouverte) => {
        if (!ouverte) return;

        await nextTick();
        boutonAnnuler.value?.focus();
    },
);

const fermer = (reponse) => emit('repondre', reponse);
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="ouverte"
                class="fixed inset-0 z-50 flex items-center justify-center p-4"
                role="dialog"
                aria-modal="true"
                :aria-label="titre"
                @keydown.esc.prevent="fermer(false)"
            >
                <!-- Le fond. Chaud et non gris : on éteint la salle, on ne
                     la remplace pas par un écran de système. -->
                <div
                    class="absolute inset-0 bg-encre-950/70 backdrop-blur-[2px]"
                    @click="fermer(false)"
                ></div>

                <Transition
                    appear
                    enter-active-class="transition duration-200 ease-out"
                    enter-from-class="opacity-0 translate-y-3 scale-[0.98]"
                >
                    <div
                        class="feuille grain-papier relative w-full max-w-md overflow-hidden p-6 text-center sm:p-8"
                    >
                        <!-- Le liseré de tête : cire pour l'irréversible,
                             laiton pour le reste. Il donne sa couleur à la
                             décision avant même qu'on ait lu le titre. -->
                        <span
                            class="absolute inset-x-0 top-0 h-[3px]"
                            :class="
                                danger
                                    ? 'bg-gradient-to-r from-transparent via-cire-500 to-transparent'
                                    : 'bg-gradient-to-r from-transparent via-laiton-400 to-transparent'
                            "
                            aria-hidden="true"
                        ></span>

                        <div class="flex justify-center">
                            <SceauDeCire :neutre="!danger" />
                        </div>

                        <h2 class="titre-ouvrage mt-4 text-xl">
                            {{ titre }}
                        </h2>

                        <p
                            v-if="texte"
                            class="mx-auto mt-3 max-w-sm text-sm leading-relaxed text-stone-600 dark:text-stone-400"
                        >
                            {{ texte }}
                        </p>

                        <template v-if="detail">
                            <Ornement court />
                            <p
                                class="mx-auto max-w-sm text-xs leading-relaxed text-stone-500 dark:text-stone-500"
                            >
                                {{ detail }}
                            </p>
                        </template>

                        <div
                            class="mt-7 flex flex-col-reverse gap-2 sm:flex-row sm:justify-center"
                        >
                            <button
                                ref="boutonAnnuler"
                                type="button"
                                class="rounded-md border border-parchemin-200 px-5 py-2 text-sm font-medium text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                                @click="fermer(false)"
                            >
                                Annuler
                            </button>

                            <button
                                type="button"
                                class="rounded-md px-5 py-2 text-sm font-medium text-parchemin-50 shadow-sm transition"
                                :class="
                                    danger
                                        ? 'bg-cire-600 hover:bg-cire-500'
                                        : 'bg-stone-800 hover:bg-stone-700 dark:bg-parchemin-100 dark:text-encre-900 dark:hover:bg-parchemin-50'
                                "
                                @click="fermer(true)"
                            >
                                {{ action }}
                            </button>
                        </div>
                    </div>
                </Transition>
            </div>
        </Transition>
    </Teleport>
</template>

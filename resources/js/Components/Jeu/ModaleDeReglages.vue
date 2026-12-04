<script setup>
import { onMounted, onUnmounted } from 'vue';

/**
 * La coquille commune des panneaux de réglages.
 *
 * Ils étaient des menus déroulants, accrochés sous leur bouton en
 * `absolute`. Cela tenait tant que le bouton vivait seul ; regroupé avec
 * les deux autres réglages personnels, le groupe porte un `overflow-hidden`
 * pour arrondir ses coins, et un enfant positionné s'y fait ROGNER. Le
 * panneau s'ouvrait bel et bien, dans une boîte de vingt-huit pixels de
 * haut : rien ne paraissait à l'écran, et rien n'échouait non plus.
 *
 * Téléportée dans le `body`, une modale ne dépend plus de ce que ses
 * ancêtres font de leur débordement. C'est la même raison qui fait
 * téléporter les infobulles de la fiche.
 */
defineProps({
    ouverte: { type: Boolean, default: false },

    /** Le titre, et une phrase pour dire à qui ces réglages appartiennent. */
    titre: { type: String, required: true },
    chapeau: { type: String, default: '' },
});

const emit = defineEmits(['fermer']);

// Escape referme, comme le clic à côté : un panneau qui ne se ferme qu'à
// la souris exclut le clavier.
const surEchap = (e) => {
    if (e.key === 'Escape') emit('fermer');
};

onMounted(() => window.addEventListener('keydown', surEchap));
onUnmounted(() => window.removeEventListener('keydown', surEchap));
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
                class="police-panneau fixed inset-0 z-50 flex items-center justify-center p-4"
                role="dialog"
                aria-modal="true"
                :aria-label="titre"
            >
                <div
                    class="absolute inset-0 bg-encre-950/70 backdrop-blur-[2px]"
                    @click="$emit('fermer')"
                ></div>

                <div
                    class="feuille grain-papier defilement-discret relative max-h-[85vh] w-full max-w-md overflow-y-auto p-6"
                >
                    <span
                        class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-transparent via-laiton-400 to-transparent"
                        aria-hidden="true"
                    ></span>

                    <button
                        type="button"
                        class="absolute right-4 top-4 rounded p-1 text-stone-400 transition hover:text-stone-800 dark:text-stone-500 dark:hover:text-stone-200"
                        aria-label="Fermer"
                        @click="$emit('fermer')"
                    >
                        <svg
                            class="h-4 w-4"
                            viewBox="0 0 20 20"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.5"
                            stroke-linecap="round"
                            aria-hidden="true"
                        >
                            <path d="M5 5l10 10M15 5L5 15" />
                        </svg>
                    </button>

                    <h2 class="titre-ouvrage pr-8 text-xl">{{ titre }}</h2>

                    <p
                        v-if="chapeau"
                        class="mt-1 text-sm text-stone-500 dark:text-stone-400"
                    >
                        {{ chapeau }}
                    </p>

                    <slot />
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

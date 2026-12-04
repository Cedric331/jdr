<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

/**
 * L'avis qui dit que le journal s'est enrichi.
 *
 * Le MJ y inscrit les PNJ rencontrés, les lieux, les quêtes, et rien ne le
 * disait : le panneau n'était rafraîchi qu'au chargement de la page. Une
 * table a joué trois heures sans voir qu'un carnet se remplissait à côté
 * d'elle.
 *
 * Discret, et il le reste : en bas à droite, hors du fil, il s'efface tout
 * seul. Une séance de deux heures en verra passer une vingtaine, et un avis
 * qui demande un geste pour disparaître finit par être subi.
 *
 * Il ne porte que le type et le titre, ce qui arrive par Reverb. Le contenu
 * reste au panneau : une entrée de lieu fait plusieurs paragraphes, et
 * quatre joueurs n'ont pas besoin de les recevoir pour lire une ligne.
 */
const props = defineProps({
    /** `{ entrees, recuA }` du store, ou null. */
    avis: { type: Object, default: null },
});

const emit = defineEmits(['vu']);

/** Assez pour lire trois lignes sans avoir à se presser. */
const DUREE = 6000;

const visible = ref(false);
const contenu = ref(null);
let minuterie = null;

const ICONES = {
    pnj: '👤',
    lieu: '🗺️',
    objet: '🎒',
    quete: '⚑',
    evenement: '✦',
    faction: '⚔',
};

watch(
    () => props.avis?.recuA,
    (recuA) => {
        if (!recuA) return;

        contenu.value = props.avis.entrees;
        visible.value = true;

        clearTimeout(minuterie);
        minuterie = setTimeout(() => (visible.value = false), DUREE);
    },
);

onUnmounted(() => clearTimeout(minuterie));

/**
 * Ouvrir le journal depuis l'avis.
 *
 * Le panneau porte la page chargée : une entrée arrivée depuis se verrait
 * absente du carnet qu'on vient d'ouvrir. On redemande donc la seule prop
 * concernée, ce qui ne coûte rien à l'IA et ne touche pas au fil.
 */
const ouvrir = () => {
    visible.value = false;
    router.reload({
        only: ['journal'],
        preserveScroll: true,
        onSuccess: () => emit('vu'),
    });
};

const titre = computed(() => {
    const entrees = contenu.value ?? [];

    if (entrees.length === 1) {
        const seule = entrees[0];

        return seule.nouvelle
            ? `${seule.libelle} : ${seule.titre}`
            : `${seule.libelle} mis à jour : ${seule.titre}`;
    }

    return `${entrees.length} entrées au journal`;
});

const icone = computed(() => {
    const entrees = contenu.value ?? [];

    return entrees.length === 1 ? (ICONES[entrees[0].type] ?? '✦') : '📖';
});
</script>

<template>
    <!-- `pointer-events-none` sur le cadre, rétabli sur la carte : l'avis
         flotte au-dessus du fil et ne doit pas en intercepter les clics
         pendant qu'il s'efface. -->
    <div
        class="pointer-events-none fixed bottom-4 right-4 z-40 flex justify-end"
        aria-live="polite"
    >
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            leave-active-class="transition duration-300 ease-in"
            leave-to-class="translate-y-1 opacity-0"
        >
            <button
                v-if="visible && contenu?.length"
                type="button"
                class="police-panneau pointer-events-auto flex max-w-xs items-start gap-2.5 rounded-lg border border-parchemin-200 bg-parchemin-50/95 px-3 py-2.5 text-left shadow-lg backdrop-blur transition hover:border-laiton-400 dark:border-encre-700 dark:bg-encre-800/95 dark:hover:border-laiton-600"
                title="Ouvrir le journal"
                @click="ouvrir"
            >
                <span class="text-base leading-none" aria-hidden="true">
                    {{ icone }}
                </span>

                <span class="min-w-0">
                    <span
                        class="mention block text-stone-500 dark:text-stone-400"
                    >
                        Journal
                    </span>
                    <span
                        class="block truncate text-xs text-stone-800 dark:text-stone-200"
                    >
                        {{ titre }}
                    </span>

                    <!-- Plusieurs entrées d'un coup : on les nomme, sinon
                         « 3 entrées » n'apprend rien et oblige à ouvrir. -->
                    <span
                        v-if="contenu.length > 1"
                        class="mt-0.5 block truncate text-[11px] text-stone-500 dark:text-stone-400"
                    >
                        {{ contenu.map((e) => e.titre).join(', ') }}
                    </span>
                </span>
            </button>
        </transition>
    </div>
</template>

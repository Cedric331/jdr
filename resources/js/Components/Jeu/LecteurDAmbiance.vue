<script setup>
import ModaleDeReglages from '@/Components/Jeu/ModaleDeReglages.vue';
import { usePartieStore } from '@/Stores/partie';
import { computed, onUnmounted, ref, watch } from 'vue';

/**
 * Le lecteur d'ambiance sonore.
 *
 * Le MJ pose le décor (taverne, pluie, combat) à la clôture ; chaque
 * joueur choisit d'écouter ou non, et à quel volume. L'écoute ne
 * s'impose jamais : c'est une préférence personnelle, gardée dans le
 * navigateur comme le thème ou le timbre de la voix.
 *
 * Les changements se font en FONDU : une taverne qui se coupe net au
 * profit d'une forêt casse l'immersion qu'elle devait servir.
 */
const store = usePartieStore();

const ouvert = ref(false);

const CLE_ACTIVE = 'jdr.ambiance.active';
const CLE_VOLUME = 'jdr.ambiance.volume';

const active = ref(localStorage.getItem(CLE_ACTIVE) === '1');
const volume = ref(
    Math.min(
        1,
        Math.max(0, parseFloat(localStorage.getItem(CLE_VOLUME)) || 0.35),
    ),
);

const enLecture = ref(false);

/** Un seul élément audio, en boucle, jamais dans le document. */
const lecteur = new Audio();
lecteur.loop = true;
lecteur.preload = 'none';

let fondu = null;

/** Glisse le volume vers une cible : le décor entre et sort en fondu. */
const glisserVers = (cible, puis) => {
    clearInterval(fondu);

    const pas = (cible - lecteur.volume) / 12;

    fondu = setInterval(() => {
        const prochain = lecteur.volume + pas;
        const fini =
            (pas >= 0 && prochain >= cible) || (pas < 0 && prochain <= cible);

        lecteur.volume = Math.min(1, Math.max(0, fini ? cible : prochain));

        if (fini) {
            clearInterval(fondu);
            puis?.();
        }
    }, 75);
};

const eteindre = () => {
    glisserVers(0, () => {
        lecteur.pause();
        enLecture.value = false;
    });
};

/**
 * Le navigateur peut refuser un départ sans geste (page rechargée avec
 * l'ambiance active) : on retente au premier clic, une fois, en silence.
 */
const jouerDesQuePossible = () => {
    lecteur
        .play()
        .then(() => {
            enLecture.value = true;
            glisserVers(volume.value);
        })
        .catch(() => {
            window.addEventListener('pointerdown', () => accorder(), {
                once: true,
            });
        });
};

/** Accorde le lecteur à l'état : l'ambiance du MJ, et mon choix d'écoute. */
const accorder = () => {
    if (!active.value || !store.ambiance) {
        eteindre();
        return;
    }

    const source = route('ambiances.ecouter', store.ambiance);

    if (lecteur.src.endsWith(source) && !lecteur.paused) {
        return;
    }

    const demarrer = () => {
        lecteur.src = source;
        lecteur.volume = 0;
        jouerDesQuePossible();
    };

    // Le décor sortant s'efface avant que le suivant n'entre.
    if (!lecteur.paused) {
        glisserVers(0, demarrer);
    } else {
        demarrer();
    }
};

watch(active, (valeur) => {
    localStorage.setItem(CLE_ACTIVE, valeur ? '1' : '0');
    accorder();
});

watch(volume, (valeur) => {
    localStorage.setItem(CLE_VOLUME, String(valeur));

    if (enLecture.value) {
        clearInterval(fondu);
        lecteur.volume = valeur;
    }
});

watch(
    () => store.ambiance,
    () => accorder(),
    { immediate: true },
);

onUnmounted(() => {
    clearInterval(fondu);
    lecteur.pause();
    lecteur.src = '';
});

const joue = computed(() => active.value && enLecture.value && store.ambiance);
</script>

<template>
    <div class="relative">
        <button
            type="button"
            class="inline-flex h-7 w-7 items-center justify-center transition"
            :class="
                joue
                    ? 'text-amber-600 dark:text-amber-300'
                    : 'text-stone-500 hover:bg-parchemin-100 hover:text-stone-800 dark:text-stone-400 dark:hover:bg-encre-700 dark:hover:text-stone-200'
            "
            :aria-expanded="ouvert"
            aria-label="Ambiance sonore"
            title="Ambiance sonore"
            @click="ouvert = !ouvert"
        >
            <svg
                class="h-4 w-4"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.7"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M9 18V6l10-2v12" />
                <circle cx="6.5" cy="18" r="2.5" />
                <circle cx="16.5" cy="16" r="2.5" />
            </svg>
        </button>

        <ModaleDeReglages
            :ouverte="ouvert"
            titre="Ambiance sonore"
            chapeau="Le maître du jeu pose le décor sonore de la scène. L'écouter est votre choix, pas le sien : ce réglage ne vaut que pour vous."
            @fermer="ouvert = false"
        >
            <label class="mt-4 flex items-center justify-between gap-3">
                <span class="text-sm text-stone-700 dark:text-stone-300">
                    Écouter les ambiances
                </span>
                <input
                    v-model="active"
                    type="checkbox"
                    class="dark:border-encre-600 h-4 w-4 rounded border-parchemin-300 text-laiton-600 focus:ring-amber-500 dark:bg-encre-800"
                />
            </label>

            <label class="mt-4 block">
                <span class="text-sm text-stone-700 dark:text-stone-300">
                    Volume
                </span>
                <input
                    v-model.number="volume"
                    type="range"
                    min="0"
                    max="1"
                    step="0.05"
                    class="mt-1 w-full accent-laiton-600"
                    :disabled="!active"
                />
            </label>

            <p class="mt-4 text-xs text-stone-500 dark:text-stone-400">
                <template v-if="store.ambiance">
                    En ce moment :
                    <span
                        class="font-medium text-stone-700 dark:text-stone-300"
                    >
                        {{ store.ambiance }}</span>.
                </template>
                <template v-else>
                    Le maître du jeu n'a pas posé d'ambiance sur cette scène.
                </template>
            </p>
        </ModaleDeReglages>
    </div>
</template>

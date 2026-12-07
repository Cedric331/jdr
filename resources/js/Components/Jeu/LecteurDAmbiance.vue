<script setup>
import ModaleDeReglages from '@/Components/Jeu/ModaleDeReglages.vue';
import {
    ATTENUATION_SOUS_LA_VOIX,
    useAmbiance,
} from '@/Composables/useAmbiance';
import { usePartieStore } from '@/Stores/partie';
import { computed, inject, onUnmounted, ref, watch } from 'vue';

/**
 * Le lecteur d'ambiance sonore.
 *
 * Le MJ pose le décor (taverne, pluie, orage) à la clôture ; chaque
 * joueur choisit d'écouter ou non, et à quel volume. L'écoute ne
 * s'impose jamais : c'est une préférence personnelle, gardée dans le
 * navigateur comme le thème ou le timbre de la voix, et elle est MUETTE
 * par défaut.
 *
 * Le son tourne EN BOUCLE tant que le décor ne change pas, et les
 * changements se font en FONDU : une taverne qui se coupe net au profit
 * d'une forêt casse l'immersion qu'elle devait servir.
 */
const store = usePartieStore();
const { active, volume } = useAmbiance();

/**
 * La voix du maître du jeu, posée sur la salle.
 *
 * L'ambiance lui cède le passage : pendant qu'elle parle, le décor
 * descend sans s'éteindre. Un orage à plein volume sous une narration
 * lue à voix haute, c'est la narration qu'on perd.
 */
const voix = inject('voix', null);

const ouvert = ref(false);
const enLecture = ref(false);

/** Un seul élément audio, en boucle, jamais dans le document. */
const lecteur = new Audio();
lecteur.loop = true;
lecteur.preload = 'none';

let fondu = null;

/** Le volume que le décor doit avoir À CET INSTANT. */
const cible = () =>
    volume.value * (voix?.enLecture?.value ? ATTENUATION_SOUS_LA_VOIX : 1);

/** Glisse le volume vers une cible : le décor entre et sort en fondu. */
const glisserVers = (vers, puis) => {
    clearInterval(fondu);

    const pas = (vers - lecteur.volume) / 12;

    fondu = setInterval(() => {
        const prochain = lecteur.volume + pas;
        const fini =
            (pas >= 0 && prochain >= vers) || (pas < 0 && prochain <= vers);

        lecteur.volume = Math.min(1, Math.max(0, fini ? vers : prochain));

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
    // `play()` rend une promesse sur les navigateurs recents, et RIEN sur
    // les anciens : on normalise, sinon le repli silencieux du refus
    // d'autoplay devient une erreur non rattrapee.
    Promise.resolve(lecteur.play())
        .then(() => {
            enLecture.value = true;
            glisserVers(cible());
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

watch(active, () => accorder());

watch(volume, () => {
    if (enLecture.value) {
        clearInterval(fondu);
        lecteur.volume = cible();
    }
});

// La voix prend la parole, ou la rend : le décor suit, en fondu, pour ne
// pas trahir le passage par un saut de niveau.
watch(
    () => voix?.enLecture?.value,
    () => {
        if (enLecture.value) {
            glisserVers(cible());
        }
    },
);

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

const pourcentage = computed(() => Math.round(volume.value * 100));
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
            chapeau="Le maître du jeu pose le décor sonore de la scène, et il tourne en boucle jusqu'à ce qu'il en change. L'écouter est votre choix, pas le sien : ce réglage ne vaut que pour vous."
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
                <span
                    class="flex items-baseline justify-between text-sm text-stone-700 dark:text-stone-300"
                >
                    Volume
                    <span class="mention text-stone-500 dark:text-stone-400">
                        {{ pourcentage }} %
                    </span>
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

            <p class="mt-2 text-xs text-stone-500 dark:text-stone-400">
                Le décor reste volontairement bas : il passe derrière le récit,
                et s'efface encore pendant que la voix du maître du jeu parle.
            </p>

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

<script setup>
import { nextTick, ref } from 'vue';

/**
 * Une infobulle, posée hors du panneau.
 *
 * Le panneau latéral défile, donc il rogne : une bulle simplement
 * `absolute` y serait coupée au bord, ou allongerait la zone de défilement.
 * Elle est donc téléportée dans le `body` et positionnée en `fixed`, puis
 * ramenée dans la fenêtre si elle en sort.
 *
 * Elle s'ouvre au survol ET au clavier ET au doigt : une explication de
 * règle qui n'existe qu'à la souris manque exactement les joueurs qui en
 * ont le plus besoin.
 */
/**
 * Le composant a deux racines, l'ancre et la bulle téléportée : Vue ne sait
 * alors pas sur laquelle poser les attributs reçus, et les laisse tomber.
 * On les dirige donc à la main vers l'ancre, qui est la seule à vivre dans
 * le flux du texte.
 */
defineOptions({ inheritAttrs: false });

const props = defineProps({
    titre: { type: String, default: null },
    texte: { type: String, required: true },
    /** D'où vient la citation, pour que le joueur puisse aller la relire. */
    source: { type: String, default: null },
});

let compteur = 0;
const id = `infobulle-${(compteur += 1)}-${Math.random().toString(36).slice(2, 8)}`;

const LARGEUR = 270;
const MARGE = 10;

const ancre = ref(null);
const bulle = ref(null);
const ouverte = ref(false);

// Hors écran au premier rendu : il faut l'avoir mesurée pour savoir où la
// mettre, et on ne veut pas la voir passer par le coin de la page.
const style = ref({ left: '-9999px', top: '0px', width: `${LARGEUR}px` });

const ouvrir = async () => {
    ouverte.value = true;
    await nextTick();

    const cible = ancre.value?.getBoundingClientRect();
    if (!cible) return;

    const hauteur = bulle.value?.getBoundingClientRect().height ?? 0;

    const gauche = Math.max(
        MARGE,
        Math.min(
            cible.left + cible.width / 2 - LARGEUR / 2,
            window.innerWidth - LARGEUR - MARGE,
        ),
    );

    // Dessous par défaut, au-dessus s'il n'y a pas la place.
    const tientDessous = cible.bottom + hauteur + MARGE < window.innerHeight;

    style.value = {
        left: `${Math.round(gauche)}px`,
        top: `${Math.round(tientDessous ? cible.bottom + 6 : cible.top - hauteur - 6)}px`,
        width: `${LARGEUR}px`,
    };
};

const fermer = () => {
    ouverte.value = false;
};
</script>

<template>
    <span
        ref="ancre"
        v-bind="$attrs"
        class="cursor-help underline decoration-stone-300 decoration-dotted underline-offset-[3px] transition-colors hover:decoration-current focus:decoration-current dark:decoration-stone-600"
        tabindex="0"
        :aria-describedby="ouverte ? id : undefined"
        @mouseenter="ouvrir"
        @mouseleave="fermer"
        @focus="ouvrir"
        @blur="fermer"
        @keydown.escape="fermer"
    >
        <slot />
    </span>

    <Teleport to="body">
        <span
            v-if="ouverte"
            :id="id"
            ref="bulle"
            role="tooltip"
            class="pointer-events-none fixed z-50 block rounded-md border border-parchemin-200 bg-parchemin-50 px-3 py-2 text-xs leading-snug text-stone-700 shadow-lg dark:border-encre-700 dark:bg-encre-900 dark:text-stone-300"
            :style="style"
        >
            <span
                v-if="titre"
                class="block font-medium text-stone-900 dark:text-stone-100"
            >
                {{ titre }}
            </span>

            <span class="mt-0.5 block">{{ texte }}</span>

            <!-- La citation est littérale : la source permet d'aller lire
                 la règle entière, et de voir qu'on n'a rien réinterprété. -->
            <span
                v-if="source"
                class="mt-1 block text-[10px] text-stone-400 dark:text-stone-500"
            >
                Règles, section {{ source }}
            </span>
        </span>
    </Teleport>
</template>

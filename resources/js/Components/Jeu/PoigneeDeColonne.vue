<script setup>
import { ref } from 'vue';

/**
 * La poignée qui règle la largeur du panneau latéral.
 *
 * Elle est utilisable à la souris, au doigt ET au clavier. Un réglage de
 * confort qui n'existe qu'à la souris exclut exactement les joueurs qui en
 * ont le plus besoin.
 */
const props = defineProps({
    modelValue: { type: Number, required: true },
    min: { type: Number, default: 260 },
    max: { type: Number, default: 680 },
    defaut: { type: Number, default: 320 },
});

const emit = defineEmits(['update:modelValue']);

const enCours = ref(false);

let departX = 0;
let largeurDepart = 0;

const borner = (valeur) =>
    Math.min(props.max, Math.max(props.min, Math.round(valeur)));

const saisir = (e) => {
    enCours.value = true;
    departX = e.clientX;
    largeurDepart = props.modelValue;

    // La capture suit le pointeur même s'il sort de la poignée : sans elle,
    // un glissement un peu vif lâche la barre au milieu de l'écran.
    e.currentTarget.setPointerCapture?.(e.pointerId);
};

const deplacer = (e) => {
    if (!enCours.value) return;

    // Le panneau est à droite : tirer vers la gauche l'élargit.
    emit('update:modelValue', borner(largeurDepart - (e.clientX - departX)));
};

const relacher = (e) => {
    if (!enCours.value) return;

    enCours.value = false;
    e.currentTarget.releasePointerCapture?.(e.pointerId);
};

const auClavier = (e) => {
    const pas = e.shiftKey ? 48 : 16;

    if (e.key === 'ArrowLeft') {
        emit('update:modelValue', borner(props.modelValue + pas));
    } else if (e.key === 'ArrowRight') {
        emit('update:modelValue', borner(props.modelValue - pas));
    } else if (e.key === 'Home') {
        emit('update:modelValue', props.defaut);
    } else {
        return;
    }

    e.preventDefault();
};
</script>

<template>
    <div
        role="separator"
        aria-orientation="vertical"
        aria-label="Largeur du panneau latéral"
        :aria-valuenow="modelValue"
        :aria-valuemin="min"
        :aria-valuemax="max"
        tabindex="0"
        title="Glisser pour redimensionner. Double-clic pour revenir à la largeur d'origine."
        class="group relative hidden w-1.5 shrink-0 cursor-col-resize touch-none bg-stone-200 transition-colors hover:bg-amber-500 dark:bg-encre-700 dark:hover:bg-amber-600 lg:block"
        :class="enCours ? 'bg-amber-500 dark:bg-amber-600' : ''"
        @pointerdown.prevent="saisir"
        @pointermove="deplacer"
        @pointerup="relacher"
        @pointercancel="relacher"
        @dblclick="emit('update:modelValue', defaut)"
        @keydown="auClavier"
    >
        <!-- Une cible de 6px se rate. La zone sensible déborde de part et
             d'autre sans élargir la barre, qui resterait une cicatrice au
             milieu de l'écran. -->
        <span
            class="absolute inset-y-0 -left-1.5 -right-1.5"
            aria-hidden="true"
        ></span>
    </div>
</template>

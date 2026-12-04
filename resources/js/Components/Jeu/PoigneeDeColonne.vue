<script setup>
import { ref } from 'vue';

/**
 * La GOUTTIÈRE entre le récit et une colonne.
 *
 * Elle fait deux choses, et c'est voulu : on y glisse pour régler la
 * largeur, et elle porte la languette de repli. Ce sont les deux gestes
 * qu'on fait sur une bordure de colonne, et les séparer obligeait à poser
 * la languette ailleurs, c'est-à-dire sur une barre de défilement.
 *
 * Large de seize pixels, mais ne montrant qu'un filet : c'est la place
 * qu'il faut pour que rien ne se chevauche, sans laisser une cicatrice au
 * milieu de l'écran.
 *
 * Utilisable à la souris, au doigt ET au clavier. Un réglage de confort
 * qui n'existe qu'à la souris exclut exactement les joueurs qui en ont le
 * plus besoin.
 */
const props = defineProps({
    modelValue: { type: Number, required: true },
    min: { type: Number, default: 260 },
    max: { type: Number, default: 680 },
    defaut: { type: Number, default: 320 },

    /**
     * De quel côté est la colonne qu'on règle.
     *
     * `droite` : le panneau est à droite, tirer vers la gauche l'élargit.
     * `gauche` : la colonne est à gauche, c'est l'inverse. Sans ce sens,
     * la poignée de gauche rétrécissait ce qu'on voulait agrandir.
     */
    sens: {
        type: String,
        default: 'droite',
        validator: (v) => ['gauche', 'droite'].includes(v),
    },

    /** Ce qu'on règle, pour les lecteurs d'écran. */
    libelle: { type: String, default: 'Largeur du panneau latéral' },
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

    const ecart = e.clientX - departX;

    emit(
        'update:modelValue',
        borner(
            props.sens === 'droite'
                ? largeurDepart - ecart
                : largeurDepart + ecart,
        ),
    );
};

const relacher = (e) => {
    if (!enCours.value) return;

    enCours.value = false;
    e.currentTarget.releasePointerCapture?.(e.pointerId);
};

const auClavier = (e) => {
    const pas = e.shiftKey ? 48 : 16;
    // La flèche qui s'éloigne du récit élargit, des deux côtés : c'est ce
    // que fait la main, et le clavier ne doit pas dire le contraire.
    const vers = props.sens === 'droite' ? 1 : -1;

    if (e.key === 'ArrowLeft') {
        emit('update:modelValue', borner(props.modelValue + pas * vers));
    } else if (e.key === 'ArrowRight') {
        emit('update:modelValue', borner(props.modelValue - pas * vers));
    } else if (e.key === 'Home') {
        emit('update:modelValue', props.defaut);
    } else {
        return;
    }

    e.preventDefault();
};
</script>

<template>
    <!-- La gouttière entière : seize pixels, de quoi loger la languette de
         repli sans qu'elle touche une barre de défilement. -->
    <div class="relative hidden w-4 shrink-0 lg:block">
        <div
            role="separator"
            aria-orientation="vertical"
            :aria-label="libelle"
            :aria-valuenow="modelValue"
            :aria-valuemin="min"
            :aria-valuemax="max"
            tabindex="0"
            title="Glisser pour redimensionner. Double-clic pour revenir à la largeur d'origine."
            class="absolute inset-y-0 left-1/2 w-1.5 -translate-x-1/2 cursor-col-resize touch-none bg-stone-200 transition-colors hover:bg-amber-500 dark:bg-encre-700 dark:hover:bg-amber-600"
            :class="enCours ? 'bg-amber-500 dark:bg-amber-600' : ''"
            @pointerdown.prevent="saisir"
            @pointermove="deplacer"
            @pointerup="relacher"
            @pointercancel="relacher"
            @dblclick="emit('update:modelValue', defaut)"
            @keydown="auClavier"
        >
            <!-- Une cible de 6px se rate. La zone sensible déborde de part
                 et d'autre sans élargir le filet, qui resterait une
                 cicatrice au milieu de l'écran. -->
            <span
                class="absolute inset-y-0 -left-[5px] -right-[5px]"
                aria-hidden="true"
            ></span>
        </div>

        <!-- La languette de repli, posée par l'appelant. Au-dessus du
             filet, elle ne déclenche aucun glissement : c'est un bouton,
             et il mange l'événement. -->
        <slot />
    </div>
</template>

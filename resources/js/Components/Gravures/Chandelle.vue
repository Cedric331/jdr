<script setup>
import { onBeforeUnmount, ref } from 'vue';

/**
 * La chandelle, gravure de frontispice de l'accueil.
 *
 * Même grammaire que toutes les gravures du Seuil : un trait régulier,
 * aucun aplat, le laiton pour seule couleur. Rien n'est téléchargé, le
 * dessin vit dans la page, conformément à la règle du projet sur les
 * ressources distantes.
 *
 * La flamme vacille, et quand elle est `eteignable`, on peut essayer de la
 * souffler du bout de la souris : elle se couche, résiste le plus souvent,
 * et cède parfois. Alors la fumée monte, la page le sait (`allumee`), et
 * la flamme reprend d'elle-même quelques secondes plus tard. Ça ne sert à
 * rien, et c'est exactement pour ça que c'est là. `motion-reduce` éteint
 * le jeu entier, flamme comprise.
 */
const props = defineProps({
    /** La flamme immobile, pour les contextes où rien ne doit bouger. */
    immobile: { type: Boolean, default: false },
    /** La souris peut essayer de la souffler. */
    eteignable: { type: Boolean, default: false },
});

const emit = defineEmits(['allumee']);

/**
 * `calme` : elle vacille. `soufflee` : elle se couche sous le souffle et
 * tient bon. `eteinte` : la fumée monte. `rallumee` : elle reprend, avec
 * le petit sursaut d'une mèche encore chaude.
 */
const phase = ref('calme');

/**
 * La flamme s'use sous l'obstination : le premier souffle ne peut jamais
 * l'éteindre, il montre seulement qu'elle réagit, puis chaque passage
 * ajoute ses chances. C'est le réglage demandé par Cédric : qu'elle
 * résiste assez pour qu'on comprenne le jeu, et qu'elle finisse par céder
 * à qui insiste.
 */
const souffles = ref(0);
const USURE_PAR_SOUFFLE = 0.12;
const CHANCE_MAXIMALE = 0.5;
const DUREE_ETEINTE = 3800;

const chanceDEteindre = () =>
    Math.min(CHANCE_MAXIMALE, USURE_PAR_SOUFFLE * (souffles.value - 1));

let minuteries = [];

const poser = (action, delai) => minuteries.push(setTimeout(action, delai));

onBeforeUnmount(() => minuteries.forEach(clearTimeout));

const mouvementReduit = () =>
    typeof window !== 'undefined' &&
    window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;

const souffler = () => {
    if (!props.eteignable || props.immobile) return;
    if (phase.value !== 'calme') return;
    if (mouvementReduit()) return;

    souffles.value += 1;

    if (Math.random() < chanceDEteindre()) {
        eteindre();

        return;
    }

    phase.value = 'soufflee';
    poser(() => {
        if (phase.value === 'soufflee') phase.value = 'calme';
    }, 450);
};

const eteindre = () => {
    phase.value = 'eteinte';
    emit('allumee', false);

    poser(() => {
        // Rallumée, elle a retrouvé toute sa résistance.
        souffles.value = 0;
        phase.value = 'rallumee';
        emit('allumee', true);
        poser(() => {
            if (phase.value === 'rallumee') phase.value = 'calme';
        }, 700);
    }, DUREE_ETEINTE);
};
</script>

<template>
    <svg
        viewBox="0 0 120 180"
        fill="none"
        stroke="currentColor"
        stroke-width="2.2"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <!-- L'origine des transformations est la base de la flamme : elle
             danse sur la mèche, elle ne tourne pas sur elle-même. -->
        <g
            class="flamme"
            :class="{
                'motion-safe:animate-vacille': !immobile && phase === 'calme',
                'flamme-soufflee': phase === 'soufflee',
                'flamme-eteinte': phase === 'eteinte',
                'flamme-rallumee': phase === 'rallumee',
            }"
        >
            <path
                d="M60 18 C70 34 75 44 75 56 C75 70 68 79 60 79 C52 79 45 70 45 56 C45 44 50 34 60 18Z"
            />
            <path
                d="M60 42 C64 49 66 54 66 59 C66 66 63 70 60 70 C57 70 54 66 54 59 C54 54 56 49 60 42Z"
                stroke-width="1.5"
            />
        </g>

        <!-- La fumée d'une mèche soufflée : deux volutes décalées, le temps
             que la flamme reprenne. -->
        <g v-if="phase === 'eteinte'" stroke-width="1.3">
            <path
                class="fumee"
                d="M60 76 C56 68 64 62 60 54 C56 46 63 40 60 32"
            />
            <path
                class="fumee fumee-seconde"
                d="M61 74 C65 66 57 60 61 52 C65 44 58 38 61 30"
            />
        </g>

        <!-- La mèche, puis le corps : une coulure à gauche, deux filets de
             hachure pour la matière. -->
        <path d="M60 79v8" stroke-width="1.5" />
        <path d="M49 87h22v44c0 3 2 4 2 7H47c0-3 2-4 2-7z" />
        <path d="M49 96c-3 4-6 4-6 9s4 6 6 4" stroke-width="1.5" />
        <path d="M55 92v38M65 95v30" stroke-width="0.9" opacity="0.55" />

        <!-- Le bougeoir. -->
        <path d="M38 138h44l6 10H32z" />
        <path d="M28 158c0-6 14-10 32-10s32 4 32 10" stroke-width="1.8" />

        <!-- La zone de souffle : invisible, un peu plus large que la
             flamme, pour que la souris ait ses chances. -->
        <circle
            v-if="eteignable && !immobile"
            class="zone-souffle"
            cx="60"
            cy="46"
            r="36"
            fill="transparent"
            stroke="none"
            @pointerenter="souffler"
        />
    </svg>
</template>

<style scoped>
.flamme {
    transform-origin: 50% 44%;
}

/* Le souffle : elle se couche d'un coup et se redresse, sans s'éteindre.
   C'est la résistance qui donne envie de réessayer. */
@keyframes souffle {
    0% {
        transform: scaleY(1);
    }
    35% {
        transform: scaleY(0.45) scaleX(1.15) rotate(10deg);
        opacity: 0.8;
    }
    100% {
        transform: scaleY(1);
    }
}

.flamme-soufflee {
    animation: souffle 0.45s ease-out;
}

/* L'extinction : elle s'écrase sur la mèche et disparaît. `forwards`
   la garde éteinte tant que la phase dure. */
@keyframes extinction {
    0% {
        transform: scaleY(1);
        opacity: 1;
    }
    40% {
        transform: scaleY(0.35) scaleX(1.2) rotate(-8deg);
        opacity: 0.7;
    }
    100% {
        transform: scaleY(0.02) scaleX(0.4);
        opacity: 0;
    }
}

.flamme-eteinte {
    animation: extinction 0.3s ease-in forwards;
}

/* Le rallumage : le sursaut d'une mèche encore chaude, un peu trop haut,
   puis la flamme reprend sa place. */
@keyframes rallumage {
    0% {
        transform: scaleY(0.05) scaleX(0.4);
        opacity: 0;
    }
    55% {
        transform: scaleY(1.18) scaleX(1.05);
        opacity: 1;
    }
    100% {
        transform: scaleY(1);
    }
}

.flamme-rallumee {
    animation: rallumage 0.65s ease-out;
}

/* La volute : elle monte, ondule à peine, et se dissout. Deux passages,
   le temps que la mèche reprenne. */
@keyframes volute {
    0% {
        transform: translateY(6px);
        opacity: 0;
    }
    18% {
        opacity: 0.55;
    }
    100% {
        transform: translateY(-26px);
        opacity: 0;
    }
}

.fumee {
    transform-origin: 50% 100%;
    animation: volute 1.9s ease-out 2;
}

.fumee-seconde {
    animation-delay: 0.85s;
    opacity: 0;
}

.zone-souffle {
    pointer-events: all;
    cursor: pointer;
}

@media (prefers-reduced-motion: reduce) {
    .flamme-soufflee,
    .flamme-eteinte,
    .flamme-rallumee,
    .fumee {
        animation: none;
    }
}
</style>

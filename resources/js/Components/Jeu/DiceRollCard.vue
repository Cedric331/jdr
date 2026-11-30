<script setup>
import { computed } from 'vue';

const props = defineProps({
    jet: { type: Object, required: true },
});

/**
 * Les règles (section 1) demandent que tout jet soit affiché avec son
 * détail : les dés, le modificateur, le total, et la difficulté annoncée.
 * Un jet dont on ne verrait que le résultat ne serait pas vérifiable.
 */
const detail = computed(() => {
    const des = (props.jet.des ?? []).join(' + ');
    const mod = props.jet.modificateur ?? 0;

    if (!des) return String(props.jet.total);

    return mod === 0 ? des : `${des} ${mod > 0 ? '+' : '−'} ${Math.abs(mod)}`;
});

const verdict = computed(() => {
    if (props.jet.critique)
        return { texte: 'Réussite critique', ton: 'critique' };
    if (props.jet.echecCritique)
        return { texte: 'Échec critique', ton: 'echec-critique' };
    if (props.jet.reussi === true)
        return { texte: 'Réussite', ton: 'reussite' };
    if (props.jet.reussi === false) return { texte: 'Échec', ton: 'echec' };

    // Sans difficulté annoncée, il n'y a rien à réussir ou à rater : c'est
    // un jet de quantité (dégâts, soins, butin).
    return null;
});

const couleurs = {
    critique:
        'border-emerald-400 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-900 dark:text-emerald-200',
    reussite:
        'border-emerald-200 dark:border-emerald-900/60 bg-emerald-50 dark:bg-emerald-950/40/60 text-emerald-900 dark:text-emerald-200',
    echec: 'border-stone-300 dark:border-encre-700 bg-stone-50 dark:bg-encre-800 text-stone-700 dark:text-stone-300',
    'echec-critique':
        'border-red-400 bg-red-50 dark:bg-red-950/40 text-red-900 dark:text-red-200',
};
</script>

<template>
    <div
        class="rounded-md border px-3 py-2 text-sm"
        :class="
            verdict
                ? couleurs[verdict.ton]
                : 'border-stone-200 bg-stone-50 text-stone-700 dark:border-encre-700 dark:bg-encre-800 dark:text-stone-300'
        "
    >
        <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
            <span class="text-base" aria-hidden="true">🎲</span>

            <span v-if="jet.personnage" class="font-medium">
                {{ jet.personnage }}
            </span>

            <span v-if="jet.raison" class="text-xs opacity-80">
                {{ jet.raison }}
            </span>

            <span
                v-if="verdict"
                class="ml-auto rounded px-1.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide"
                :class="
                    jet.critique || jet.echecCritique
                        ? 'bg-white dark:bg-encre-800/70'
                        : 'bg-white dark:bg-encre-800/50'
                "
            >
                {{ verdict.texte }}
            </span>
        </div>

        <p class="mt-1 font-mono text-xs">
            {{ jet.expression }} :
            <span class="opacity-75">{{ detail }}</span>
            =
            <span class="text-sm font-bold">{{ jet.total }}</span>
            <template
                v-if="jet.difficulte !== null && jet.difficulte !== undefined"
            >
                <span class="opacity-75"> contre {{ jet.difficulte }}</span>
            </template>
        </p>
    </div>
</template>

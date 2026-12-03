<script setup>
/**
 * Les dés, une fois tombés. Ils ne changeront plus.
 *
 * Montrer le tirage en entier est ce qui rend crédible la promesse des
 * règles : aucune relance, l'interprétation seule peut changer.
 */
defineProps({
    tirage: Object,
});
</script>

<template>
    <div
        class="rounded-lg border border-parchemin-200 bg-parchemin-100 p-5 dark:border-encre-700 dark:bg-encre-800"
    >
        <h3
            class="text-xs font-medium uppercase tracking-wide text-stone-500 dark:text-stone-400"
        >
            Vos dés
        </h3>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            <span
                v-for="(v, i) in tirage.valeurs"
                :key="i"
                class="inline-flex h-9 w-9 items-center justify-center rounded border border-parchemin-200 bg-parchemin-50 font-mono text-sm text-stone-800 dark:border-encre-700 dark:bg-encre-800 dark:text-stone-200"
            >
                {{ v }}
            </span>
        </div>
        <p class="mt-3 text-sm text-stone-600 dark:text-stone-400">
            Fortune de départ :
            <span class="font-mono">{{ tirage.fortuneBrute }}</span>
            × {{ tirage.multiplicateur }} =
            <span class="font-mono">{{ tirage.fortune }}</span>
            pa
        </p>
        <p class="mt-2 text-xs text-stone-500 dark:text-stone-400">
            Ces six dés ont été lancés une seule fois, par le serveur. Ils ne
            seront pas relancés : demander une autre version change
            l'interprétation, jamais les valeurs.
        </p>
    </div>
</template>

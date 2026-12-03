<script setup>
/**
 * Le dialogue : ce que le MJ explique, ce que le joueur demande en retour.
 *
 * Le va-et-vient est conservé en entier (creation_echanges) : un joueur qui
 * relit sa création doit retrouver pourquoi le MJ a tranché comme il l'a
 * fait.
 */
defineProps({
    echanges: Array,
});
</script>

<template>
    <div
        class="space-y-3 rounded-lg border border-parchemin-200 bg-parchemin-50 p-5 dark:border-encre-700 dark:bg-encre-800 sm:p-6"
    >
        <h3
            class="text-xs font-medium uppercase tracking-wide text-stone-500 dark:text-stone-400"
        >
            Avec le maître du jeu
        </h3>

        <div
            v-for="(echange, i) in echanges"
            :key="i"
            :class="
                echange.de === 'mj'
                    ? ''
                    : 'rounded-md bg-parchemin-100 px-3 py-2 dark:bg-encre-800'
            "
        >
            <p class="text-xs font-medium text-stone-500 dark:text-stone-400">
                {{ echange.de === 'mj' ? 'Maître du jeu' : 'Vous' }}
            </p>
            <p
                class="mt-0.5 whitespace-pre-wrap leading-relaxed"
                :class="
                    echange.de === 'mj'
                        ? 'font-serif text-[15px] text-stone-800 dark:text-stone-200'
                        : 'text-sm text-stone-600 dark:text-stone-400'
                "
            >
                {{ echange.texte }}
            </p>
        </div>
    </div>
</template>

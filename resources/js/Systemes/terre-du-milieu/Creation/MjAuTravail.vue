<script setup>
/**
 * Le MJ travaille. L'écran dit ce qui se passe plutôt que de laisser le
 * joueur devant un formulaire figé.
 */
import IndicateurAttente from '@/Components/Jeu/IndicateurAttente.vue';
</script>

<template>
    <div
        class="animate-apparait rounded-lg border border-parchemin-200 bg-parchemin-50 p-6 dark:border-encre-700 dark:bg-encre-800 sm:p-8"
    >
        <IndicateurAttente
            titre="Le maître du jeu écrit votre fiche"
            detail="Il répartit vos valeurs selon ce que vous avez décrit, applique les bonus de votre peuple et choisit son équipement. Comptez une poignée de secondes."
        />

        <ol class="mt-6 space-y-3 text-sm">
            <li
                class="flex items-center gap-2 text-emerald-800 dark:text-emerald-300"
            >
                <span aria-hidden="true">✓</span>
                Six d20 lancés par le serveur
            </li>
            <li
                class="flex items-center gap-2 text-emerald-800 dark:text-emerald-300"
            >
                <span aria-hidden="true">✓</span>
                Fortune de départ tirée
            </li>
            <li
                class="flex items-center gap-2 text-stone-500 dark:text-stone-400"
            >
                <span
                    class="inline-block h-3 w-3 animate-pulse-slow rounded-full border-2 border-amber-600"
                    aria-hidden="true"
                ></span>
                Interprétation par le maître du jeu
            </li>
        </ol>
    </div>
</template>

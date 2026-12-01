<script setup>
/**
 * « Il se passe quelque chose, et voici quoi. »
 *
 * Tout ce qui demande un appel au maître du jeu part en file d'attente : la
 * requête HTTP rend la main bien avant que le MJ ait écrit un mot. Sans un
 * signe clair, l'écran est indiscernable d'un écran mort, et le joueur
 * attend sans savoir s'il attend pour rien.
 *
 * Le même composant porte les deux états, et c'est voulu : l'échec doit
 * apparaître exactement là où l'attente était affichée. Le chercher ailleurs,
 * c'est ne jamais le trouver.
 */
import DeQuiRoule from '@/Components/Jeu/DeQuiRoule.vue';

defineProps({
    /** Le titre, à l'infinitif de ce que fait le MJ. */
    titre: { type: String, required: true },

    /** Ce qu'il fait exactement, en une phrase. */
    detail: { type: String, default: '' },

    /**
     * La raison de l'échec. Renseignée, elle remplace l'attente : le dé
     * s'arrête, et le message prend la place de la promesse.
     */
    erreur: { type: String, default: null },

    /** Compact : une ligne, pour un bandeau déjà dense. */
    discret: { type: Boolean, default: false },
});
</script>

<template>
    <div
        class="flex animate-apparait items-start gap-3 rounded-lg border px-4 py-3"
        :class="
            erreur
                ? 'border-rose-300 bg-rose-50 dark:border-rose-900 dark:bg-rose-950/40'
                : 'border-parchemin-200 bg-parchemin-50 dark:border-encre-700 dark:bg-encre-800/60'
        "
        role="status"
        aria-live="polite"
    >
        <!-- Il roule tant qu'on attend, il s'immobilise et rougit quand
             c'est fini : la forme reste la même, c'est l'état qui change. -->
        <DeQuiRoule class="mt-0.5 h-6 w-6" :arrete="Boolean(erreur)" />

        <div class="min-w-0">
            <p
                class="text-sm font-medium"
                :class="
                    erreur
                        ? 'text-rose-900 dark:text-rose-200'
                        : 'text-stone-800 dark:text-stone-200'
                "
            >
                {{ erreur ? 'Cela n’a pas abouti' : titre }}
            </p>

            <p
                v-if="erreur || (detail && !discret)"
                class="mt-0.5 text-xs leading-relaxed"
                :class="
                    erreur
                        ? 'text-rose-800 dark:text-rose-300'
                        : 'text-stone-600 dark:text-stone-400'
                "
            >
                {{ erreur || detail }}
            </p>

            <!-- Ce que le joueur peut faire, et que lui seul peut décider. -->
            <div v-if="erreur || $slots.actions" class="mt-2">
                <slot name="actions" />
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import RecitDuMj from '@/Components/Jeu/RecitDuMj.vue';

/**
 * L'échange privé avec le maître du jeu.
 *
 * Ces messages vivaient dans le fil commun, distingués par une bordure.
 * Ça ne suffisait pas : une réponse privée y ressemblait à une narration,
 * et rien ne disait assez fort que personne d'autre ne la lisait. Ici le
 * secret se voit, parce qu'il a son propre endroit.
 *
 * On n'y écrit pas : une action se joue dans le composeur, sur le canal
 * privé. Deux endroits pour écrire la même chose feraient hésiter au
 * mauvais moment, celui où l'on veut justement que ce soit discret.
 */
defineProps({
    messages: { type: Array, default: () => [] },
});

const heure = (date) =>
    new Date(date).toLocaleTimeString('fr-FR', {
        hour: '2-digit',
        minute: '2-digit',
    });

const estDuMj = (message) => message.auteurType === 'mj';
</script>

<template>
    <div class="p-4">
        <p
            v-if="messages.length === 0"
            class="text-sm text-stone-500 dark:text-stone-400"
        >
            Rien de privé pour le moment. Ce que vous écrivez au maître du jeu
            sur le canal privé, et ce qu'il vous répond, arrivera ici : vous
            seul le lisez.
        </p>

        <template v-else>
            <p
                class="mb-3 rounded border border-amber-200 bg-amber-50/70 px-2 py-1.5 text-[11px] leading-snug text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"
            >
                Vous seul lisez cette page. Les autres joueurs n'en voient rien,
                pas même qu'elle existe.
            </p>

            <ul class="space-y-3">
                <li v-for="message in messages" :key="message.id">
                    <div class="flex items-baseline justify-between gap-2">
                        <span
                            class="text-xs font-medium"
                            :class="
                                estDuMj(message)
                                    ? 'text-amber-800 dark:text-amber-300'
                                    : 'text-stone-600 dark:text-stone-400'
                            "
                        >
                            {{
                                estDuMj(message)
                                    ? 'Le maître du jeu'
                                    : (message.personnage ?? 'Vous')
                            }}
                        </span>
                        <span
                            v-if="message.horsFiction"
                            class="rounded bg-parchemin-200 px-1.5 py-0.5 text-[10px] text-stone-600 dark:bg-encre-700 dark:text-stone-300"
                        >
                            Question de règle
                        </span>
                        <time
                            class="ml-auto shrink-0 text-[11px] text-stone-400 dark:text-stone-500"
                            :datetime="message.date"
                        >
                            {{ heure(message.date) }}
                        </time>
                    </div>

                    <!-- Le récit du MJ garde sa mise en forme, répliques
                         comprises : une réponse privée reste du jeu. -->
                    <RecitDuMj
                        v-if="estDuMj(message)"
                        class="mt-1"
                        :texte="message.contenu"
                        :segments="message.segments"
                    />
                    <p
                        v-else
                        class="texte-action mt-1 whitespace-pre-line text-stone-700 dark:text-stone-300"
                    >
                        {{ message.contenu }}
                    </p>
                </li>
            </ul>
        </template>
    </div>
</template>

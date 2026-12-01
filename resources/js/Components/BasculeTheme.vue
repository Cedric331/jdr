<script setup>
import { useTheme } from '@/Composables/useTheme';

defineProps({
    /** Compact dans la salle de jeu, où la place manque. */
    compact: { type: Boolean, default: false },
});

const { sombre, basculer } = useTheme();
</script>

<template>
    <button
        type="button"
        class="inline-flex items-center justify-center rounded-md text-stone-500 transition hover:bg-parchemin-100 hover:text-stone-800 dark:text-stone-400 dark:hover:bg-encre-700 dark:hover:text-stone-200"
        :class="compact ? 'h-7 w-7' : 'h-9 w-9'"
        :aria-pressed="sombre"
        :title="sombre ? 'Passer en clair' : 'Passer en sombre'"
        :aria-label="sombre ? 'Passer en clair' : 'Passer en sombre'"
        @click="basculer"
    >
        <!-- Lune quand on est en clair, soleil quand on est en sombre :
             l'icône annonce où l'on va, pas où l'on est. -->
        <svg
            v-if="!sombre"
            class="h-4 w-4"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.7"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
        >
            <path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z" />
        </svg>

        <svg
            v-else
            class="h-4 w-4"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.7"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
        >
            <circle cx="12" cy="12" r="4" />
            <path
                d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"
            />
        </svg>
    </button>
</template>

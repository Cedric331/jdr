<script setup>
import { Link } from '@inertiajs/vue3';
import Logo from '@/Components/Logo.vue';
import Ornement from '@/Components/Ornement.vue';

/**
 * Un document public : pages légales, et tout ce qui se lit sans compte.
 *
 * Le gabarit invité centre une petite feuille de formulaire ; un texte
 * juridique a besoin d'une vraie colonne de lecture. Même matière que le
 * reste du Seuil, et rien d'interactif : on lit, puis on repart.
 */
defineProps({
    titre: { type: String, required: true },
});
</script>

<template>
    <div
        class="grain-papier min-h-screen bg-parchemin-100 px-4 py-10 dark:bg-encre-950 sm:px-6"
    >
        <div class="mx-auto max-w-2xl">
            <Link
                href="/"
                class="group flex flex-col items-center gap-2 rounded-md"
            >
                <Logo
                    class="h-8 w-8 text-laiton-500 transition group-hover:text-laiton-400 dark:text-laiton-400"
                />
                <span class="titre-ouvrage text-xl">La table</span>
            </Link>

            <div
                class="feuille grain-papier exlibris relative mt-8 px-6 py-8 sm:px-10"
            >
                <h1 class="titre-ouvrage text-2xl">{{ titre }}</h1>

                <div
                    class="prose-legal mt-6 space-y-4 text-[0.95rem] leading-relaxed text-stone-700 dark:text-stone-300"
                >
                    <slot />
                </div>
            </div>

            <Ornement />

            <p class="text-center text-xs text-stone-500 dark:text-stone-500">
                <Link href="/" class="underline underline-offset-2">
                    Retour à l'accueil
                </Link>
            </p>
        </div>
    </div>
</template>

<style scoped>
/* Les titres de section du document, sans classe à répéter. */
.prose-legal :deep(h2) {
    font-family: var(--jdr-police-recit);
    font-size: 1.1rem;
    font-weight: 600;
    letter-spacing: 0.02em;
    margin-top: 1.8rem;
    color: theme('colors.stone.900');
}

:global(.dark) .prose-legal :deep(h2) {
    color: theme('colors.stone.100');
}

.prose-legal :deep(ul) {
    list-style: disc;
    padding-left: 1.3rem;
}

.prose-legal :deep(li)::marker {
    color: theme('colors.laiton.500');
}
</style>

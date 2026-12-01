<script setup>
import { Link } from '@inertiajs/vue3';
import Ornement from '@/Components/Ornement.vue';

/**
 * L'entrée du site : la première page, et longtemps la seule qu'un invité
 * verra. Elle doit dire en un coup d'œil de quoi il s'agit.
 *
 * Le fond n'est pas un aplat mais une lumière posée au centre, comme une
 * bougie sur une table : le regard tombe là où se trouve la feuille. Rien
 * n'est téléchargé pour cela, ce sont deux dégradés et un grain en SVG.
 */
</script>

<template>
    <div
        class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-parchemin-100 px-6 py-12 dark:bg-encre-950"
    >
        <!-- La bougie. Chaude et très diffuse : on doit la sentir avant de
             la remarquer. -->
        <div
            class="pointer-events-none absolute inset-0"
            style="
                background:
                    radial-gradient(
                        60rem 40rem at 50% -10%,
                        rgba(189, 162, 112, 0.18),
                        transparent 70%
                    ),
                    radial-gradient(
                        40rem 30rem at 50% 110%,
                        rgba(154, 58, 49, 0.07),
                        transparent 70%
                    );
            "
            aria-hidden="true"
        ></div>
        <div class="grain-papier pointer-events-none absolute inset-0"></div>

        <div class="relative w-full sm:max-w-md">
            <Link
                href="/"
                class="group flex flex-col items-center gap-2 rounded-md"
            >
                <svg
                    class="h-9 w-9 text-laiton-500 transition group-hover:text-laiton-400 dark:text-laiton-400"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.2"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M12 1.8 21 7v10l-9 5.2L3 17V7z" />
                    <path d="M12 6.4l5.6 9.2H6.4z" />
                    <path d="M12 6.4V1.8M17.6 15.6 21 17M6.4 15.6 3 17" />
                </svg>

                <span class="titre-ouvrage text-2xl"> La table </span>
            </Link>

            <p
                class="mention mt-2 text-center text-laiton-600 dark:text-laiton-400"
            >
                Jeu de rôle narratif
            </p>

            <div class="feuille grain-papier relative mt-8 px-6 py-8 sm:px-9">
                <!-- Le liseré de tête, comme le bandeau d'un document
                     officiel. Il n'a pas d'autre fonction que de dire
                     « ceci est une pièce, pas une boîte de dialogue ». -->
                <span
                    class="absolute inset-x-8 top-0 h-px bg-gradient-to-r from-transparent via-laiton-400 to-transparent"
                    aria-hidden="true"
                ></span>

                <slot />
            </div>

            <Ornement />

            <p
                class="text-center text-xs leading-relaxed text-stone-500 dark:text-stone-500"
            >
                Plusieurs joueurs, chacun chez soi, la même histoire.
            </p>
        </div>
    </div>
</template>

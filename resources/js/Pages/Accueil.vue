<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Ornement from '@/Components/Ornement.vue';
</script>

<template>
    <Head title="Accueil" />

    <div
        class="grain-papier relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-encre-950 px-6 py-16 text-stone-100"
    >
        <!-- Une lueur chaude, très basse en opacité : l'écran d'accueil
             annonce une veillée, pas un tableau de bord. -->
        <div
            class="pointer-events-none absolute left-1/2 top-0 h-[32rem] w-[32rem] -translate-x-1/2 -translate-y-1/3 rounded-full bg-amber-500/10 blur-3xl"
            aria-hidden="true"
        ></div>

        <div class="relative w-full max-w-xl text-center">
            <!-- Le de, comme partout ailleurs. C'est la premiere chose que
                 voit un invite, et il doit la reconnaitre ensuite. -->
            <svg
                class="mx-auto h-10 w-10 text-laiton-400"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.1"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M12 1.8 21 7v10l-9 5.2L3 17V7z" />
                <path d="M12 6.4l5.6 9.2H6.4z" />
                <path d="M12 6.4V1.8M17.6 15.6 21 17M6.4 15.6 3 17" />
            </svg>

            <p
                class="mt-5 text-[0.68rem] font-medium uppercase tracking-[0.2em] text-laiton-400"
            >
                Jeu de rôle narratif
            </p>

            <h1
                class="mt-4 font-serif text-4xl leading-tight tracking-tight sm:text-5xl"
            >
                Une table, plusieurs maisons
            </h1>

            <p
                class="mx-auto mt-5 max-w-md text-lg leading-relaxed text-stone-400 dark:text-stone-500"
            >
                Chacun chez soi, une même partie. Claude tient le rôle du maître
                du jeu : il décrit, il arbitre, il se souvient.
            </p>

            <div class="mt-10">
                <Link
                    :href="route('login')"
                    class="inline-flex items-center rounded-md bg-parchemin-50 px-7 py-3 text-base font-medium text-encre-950 ring-1 ring-laiton-400/40 transition hover:bg-parchemin-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 focus-visible:ring-offset-2 focus-visible:ring-offset-encre-950"
                >
                    Rejoindre la table
                </Link>
            </div>

            <Ornement />

            <p class="text-sm text-stone-500">
                L'inscription se fait uniquement sur invitation. Demandez son
                lien à l'hôte de votre partie.
            </p>
        </div>
    </div>
</template>

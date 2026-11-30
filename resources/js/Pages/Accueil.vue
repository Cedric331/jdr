<script setup>
import { Head, Link } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Accueil" />

    <div
        class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-stone-900 px-6 py-16 text-stone-100 dark:bg-encre-950"
    >
        <!-- Une lueur chaude, très basse en opacité : l'écran d'accueil
             annonce une veillée, pas un tableau de bord. -->
        <div
            class="pointer-events-none absolute left-1/2 top-0 h-[32rem] w-[32rem] -translate-x-1/2 -translate-y-1/3 rounded-full bg-amber-500/10 blur-3xl"
            aria-hidden="true"
        ></div>

        <div class="relative w-full max-w-xl text-center">
            <p class="text-xs uppercase tracking-[0.2em] text-amber-500/80">
                Jeu de rôle en ligne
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
                    class="inline-flex items-center rounded-md bg-amber-600 px-6 py-3 text-base font-medium text-stone-950 transition hover:bg-amber-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 focus-visible:ring-offset-2 focus-visible:ring-offset-stone-900"
                >
                    Rejoindre la table
                </Link>
            </div>

            <p class="mt-10 text-sm text-stone-500 dark:text-stone-400">
                L'inscription se fait uniquement sur invitation. Demandez son
                lien à l'hôte de votre partie.
            </p>
        </div>
    </div>
</template>

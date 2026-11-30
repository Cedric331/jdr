<script setup>
import { Head, Link } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Accueil" />

    <div
        class="flex min-h-screen flex-col items-center justify-center bg-stone-900 px-6 py-12 text-stone-100"
    >
        <div class="w-full max-w-xl text-center">
            <h1 class="font-serif text-4xl tracking-tight sm:text-5xl">
                Une table de jeu de rôle
            </h1>
            <p class="mt-4 text-lg text-stone-400">
                Plusieurs joueurs, chacun chez soi, une même partie. Claude tient
                le rôle du maître du jeu.
            </p>

            <div class="mt-10">
                <Link
                    :href="route('login')"
                    class="inline-flex items-center rounded-md bg-amber-600 px-6 py-3 text-base font-medium text-white transition hover:bg-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-400 focus:ring-offset-2 focus:ring-offset-stone-900"
                >
                    Se connecter
                </Link>
            </div>

            <p class="mt-8 text-sm text-stone-500">
                L'inscription se fait uniquement sur invitation. Demandez son
                lien à l'hôte de votre partie.
            </p>
        </div>
    </div>
</template>

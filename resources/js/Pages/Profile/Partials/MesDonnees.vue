<script setup>
import { Link } from '@inertiajs/vue3';

/**
 * La portabilité en libre service : tout ce que le site sait du compte,
 * en un fichier JSON. Un vrai lien et non un appel passé par Inertia :
 * c'est un téléchargement, le navigateur sait faire.
 */
</script>

<template>
    <section>
        <header>
            <h2 class="font-serif text-lg text-stone-900 dark:text-stone-100">
                Mes données
            </h2>

            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                Emportez tout ce que le site sait de vous : votre compte, vos
                préférences, et chaque partie où vous avez votre place, telle
                que vous pouvez la lire. Ce que vous ne voyez pas à l'écran (les
                messages privés des autres, les jets encore cachés, les carnets
                des autres joueurs) n'entre pas davantage dans ce fichier. Ce
                que le site collecte, et pourquoi, est décrit dans la
                <Link
                    :href="route('confidentialite')"
                    class="underline underline-offset-2"
                    >politique de confidentialité</Link
                >.
            </p>
        </header>

        <div class="mt-6">
            <a
                :href="route('profile.export')"
                class="inline-flex items-center rounded-md border border-transparent bg-stone-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-stone-700 focus:bg-stone-700 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-2 active:bg-stone-900 dark:bg-stone-200 dark:text-stone-800 dark:hover:bg-white dark:focus:bg-white dark:focus:ring-offset-encre-800 dark:active:bg-stone-300"
            >
                Télécharger mes données (JSON)
            </a>

            <p class="mt-3 text-xs text-stone-500 dark:text-stone-400">
                Chaque partie a aussi son export, depuis le registre « Mes
                parties » : c'est le même contenu, table par table.
            </p>
        </div>
    </section>
</template>

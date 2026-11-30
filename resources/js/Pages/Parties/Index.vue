<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    parties: Array,
});

const TONS = {
    brouillon:
        'bg-stone-100 dark:bg-encre-700 text-stone-600 dark:text-stone-400 ring-stone-200',
    en_cours:
        'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-300 ring-emerald-200',
    en_pause:
        'bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 ring-amber-200',
    terminee:
        'bg-stone-100 dark:bg-encre-700 text-stone-500 dark:text-stone-400 ring-stone-200',
};
</script>

<template>
    <Head title="Mes parties" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1
                    class="font-serif text-2xl tracking-tight text-stone-900 dark:text-stone-100"
                >
                    Mes parties
                </h1>
                <Link
                    :href="route('parties.create')"
                    class="rounded-md bg-stone-800 px-4 py-2 text-sm font-medium text-parchemin-50 shadow-sm transition hover:bg-stone-700 dark:bg-stone-100 dark:text-encre-900 dark:hover:bg-white"
                >
                    Créer une partie
                </Link>
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
                <!-- Première visite : on ne laisse pas l'écran vide sans
                     dire ce qu'il faut faire. -->
                <div
                    v-if="parties.length === 0"
                    class="rounded-lg border border-dashed border-parchemin-200 bg-parchemin-50 px-6 py-16 text-center dark:border-encre-700 dark:bg-encre-800"
                >
                    <h2
                        class="font-serif text-xl text-stone-800 dark:text-stone-200"
                    >
                        La table est encore vide
                    </h2>
                    <p
                        class="mx-auto mt-3 max-w-sm text-sm leading-relaxed text-stone-600 dark:text-stone-400"
                    >
                        Créez une partie, invitez vos joueurs avec un lien, et
                        chacun décrira son personnage. Le MJ écrira la scène
                        d'ouverture quand tout le monde sera prêt.
                    </p>
                    <Link
                        :href="route('parties.create')"
                        class="mt-6 inline-flex rounded-md bg-stone-800 px-4 py-2 text-sm font-medium text-parchemin-50 transition hover:bg-stone-700 dark:bg-stone-100 dark:text-encre-900 dark:hover:bg-white"
                    >
                        Créer ma première partie
                    </Link>
                </div>

                <ul v-else class="space-y-3">
                    <li v-for="partie in parties" :key="partie.id">
                        <Link
                            :href="route('parties.show', partie.slug)"
                            class="group block rounded-lg border border-parchemin-200 bg-parchemin-50 p-5 transition hover:border-stone-300 hover:bg-white dark:border-encre-700 dark:bg-encre-800 dark:hover:bg-encre-700"
                        >
                            <div
                                class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-2"
                            >
                                <h2
                                    class="font-serif text-lg text-stone-900 transition group-hover:text-stone-700 dark:text-stone-100"
                                >
                                    {{ partie.titre }}
                                </h2>
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-xs ring-1 ring-inset"
                                    :class="
                                        TONS[partie.statutCle] ?? TONS.brouillon
                                    "
                                >
                                    {{ partie.statut }}
                                </span>
                            </div>

                            <p
                                class="mt-1.5 text-sm text-stone-500 dark:text-stone-400"
                            >
                                {{ partie.regles }} ·
                                {{ partie.joueurs }}
                                {{ partie.joueurs > 1 ? 'joueurs' : 'joueur' }}
                                <span v-if="partie.role === 'hote'">
                                    · vous êtes l'hôte</span
                                >
                            </p>

                            <p
                                v-if="partie.derniereSeance"
                                class="mt-1 text-xs text-stone-400 dark:text-stone-500"
                            >
                                Dernière séance {{ partie.derniereSeance }}
                            </p>
                            <p
                                v-else
                                class="mt-1 text-xs text-stone-400 dark:text-stone-500"
                            >
                                Jamais jouée
                            </p>
                        </Link>
                    </li>
                </ul>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

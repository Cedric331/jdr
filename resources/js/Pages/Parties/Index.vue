<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    parties: Array,
});
</script>

<template>
    <Head title="Mes parties" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Mes parties
                </h2>
                <Link
                    :href="route('parties.create')"
                    class="rounded-md bg-amber-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-amber-500"
                >
                    Créer une partie
                </Link>
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
                <div
                    v-if="parties.length === 0"
                    class="rounded-lg border border-dashed border-gray-300 bg-white p-12 text-center"
                >
                    <p class="text-gray-600">Aucune partie pour le moment.</p>
                    <p class="mt-2 text-sm text-gray-500">
                        Créez-en une, puis invitez vos joueurs avec un lien.
                    </p>
                </div>

                <ul v-else class="space-y-3">
                    <li
                        v-for="partie in parties"
                        :key="partie.id"
                        class="overflow-hidden rounded-lg bg-white shadow-sm transition hover:shadow"
                    >
                        <Link
                            :href="route('parties.show', partie.slug)"
                            class="block p-5"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <h3 class="font-serif text-lg text-gray-900">
                                    {{ partie.titre }}
                                </h3>
                                <span
                                    class="rounded-full bg-stone-100 px-3 py-1 text-xs text-stone-700"
                                >
                                    {{ partie.statut }}
                                </span>
                            </div>
                            <p class="mt-1 text-sm text-gray-500">
                                {{ partie.regles }} ·
                                {{ partie.joueurs }}
                                {{ partie.joueurs > 1 ? 'joueurs' : 'joueur' }}
                                <span v-if="partie.role === 'hote'">
                                    · hôte</span
                                >
                            </p>
                        </Link>
                    </li>
                </ul>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

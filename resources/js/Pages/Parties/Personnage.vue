<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { creationDuSysteme, gabaritDeCreation } from '@/Systemes/registre';

const props = defineProps({
    partie: Object,
    personnage: Object,
    retouchesRestantes: Number,
    choix: Object,
    enAttente: Array,
});

/**
 * L'écran de création du JEU de cette partie.
 *
 * La page ne garde que le cadre : le titre, le retour vers la salle et la
 * colonne de lecture. Tout ce qui parle de peuples, de talents ou de dés
 * appartient au jeu, et deux jeux ne posent pas les mêmes questions.
 */
const creationDuJeu = creationDuSysteme(props.partie.systeme);

const gabarit = computed(() =>
    gabaritDeCreation(props.partie.systeme, props.personnage?.etat !== 'prete'),
);
</script>

<template>
    <Head title="Votre personnage" />

    <AuthenticatedLayout :largeur="gabarit.page">
        <template #header>
            <div class="flex items-baseline justify-between">
                <h2
                    class="text-xl font-semibold leading-tight text-stone-800 dark:text-stone-200"
                >
                    Votre personnage
                </h2>
                <Link
                    :href="route('parties.show', partie.slug)"
                    class="text-sm text-stone-600 underline hover:text-stone-900 dark:text-stone-400 dark:hover:text-stone-100"
                >
                    {{ partie.titre }}
                </Link>
            </div>
        </template>

        <div class="py-8">
            <div
                class="mx-auto space-y-6 px-4 sm:px-6 lg:px-8"
                :class="gabarit.contenu"
            >
                <component
                    :is="creationDuJeu"
                    :partie="partie"
                    :personnage="personnage"
                    :retouches-restantes="retouchesRestantes"
                    :choix="choix"
                    :en-attente="enAttente"
                />
            </div>
        </div>
    </AuthenticatedLayout>
</template>

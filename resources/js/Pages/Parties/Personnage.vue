<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, watch } from 'vue';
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

/**
 * La fiche s'écrit dans un job : la page ne l'apprend pas toute seule.
 *
 * Elle restait donc sur « le maître du jeu écrit votre fiche » jusqu'à ce
 * que le joueur pense à recharger, alors que sa fiche était prête depuis
 * une minute. On redemande la page tant qu'on attend.
 *
 * Par requête et non par WebSocket, délibérément : une clé Reverb absente
 * du build ne casse rien, elle rend juste `window.Echo` indéfini, et c'est
 * l'écran où cette panne-là ne se verrait pas. Une requête toutes les
 * trois secondes, le temps d'écrire une fiche, ne se compare à rien.
 */
const ATTENTE_MS = 3000;

/** Le job expire à 180 s : au-delà, plus personne n'écrit cette fiche. */
const ESSAIS_MAX = 80;

let minuterie = null;
let essais = 0;

const cesserDAttendre = () => {
    if (minuterie !== null) {
        clearInterval(minuterie);
        minuterie = null;
    }
};

const attendreLaFiche = () => {
    if (minuterie !== null) return;

    essais = 0;
    minuterie = setInterval(() => {
        if ((essais += 1) > ESSAIS_MAX) {
            cesserDAttendre();

            return;
        }

        // Sans `preserveState` : garder l'état empêcherait justement la
        // page de changer, or c'est ce changement qu'on attend.
        router.reload({ preserveScroll: true });
    }, ATTENTE_MS);
};

watch(
    () => props.personnage?.etat,
    (etat) => (etat === 'en_attente' ? attendreLaFiche() : cesserDAttendre()),
    { immediate: true },
);

onBeforeUnmount(cesserDAttendre);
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

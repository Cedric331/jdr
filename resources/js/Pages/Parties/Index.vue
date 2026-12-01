<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import ModaleDeConfirmation from '@/Components/ModaleDeConfirmation.vue';
import { useConfirmation } from '@/Composables/useConfirmation';

defineProps({
    parties: Array,
});

/**
 * Supprimer une partie.
 *
 * Réservé au propriétaire par la policy, et annoncé en entier avant d'agir :
 * ce n'est pas la table de celui qui clique, c'est celle de tout le monde.
 * Ce qui survit est dit aussi, parce que c'est contre-intuitif : les coûts
 * restent, pour qu'une facture puisse encore se vérifier, et la Chronique
 * aussi, parce qu'elle appartient aux parties suivantes.
 */
const confirmation = useConfirmation();

const supprimer = async (partie) => {
    const accorde = await confirmation.demander({
        titre: `Supprimer « ${partie.titre} » ?`,
        texte:
            'Le fil, les personnages, le journal et les résumés seront ' +
            'effacés, pour tous les joueurs. Cela ne se défait pas.',
        detail:
            'L’historique des coûts et les entrées de Chronique déjà ' +
            'publiées sont conservés : une facture doit rester vérifiable, ' +
            'et ce que le monde a retenu appartient aux parties suivantes.',
        action: 'Supprimer',
        danger: true,
    });

    if (!accorde) return;

    router.delete(route('parties.destroy', partie.slug), {
        preserveScroll: true,
    });
};

/**
 * Le statut, en petites capitales plutôt qu'en pastille colorée.
 *
 * Une pastille est le vocabulaire d'un tableau de bord. Ici l'état d'une
 * partie se lit comme la mention portée en tête d'un dossier : discrète,
 * mais présente sur chaque feuille.
 */
const TONS = {
    brouillon: 'text-stone-500 dark:text-stone-500',
    en_cours: 'text-emerald-700 dark:text-emerald-400',
    en_pause: 'text-amber-700 dark:text-amber-500',
    terminee: 'text-stone-400 dark:text-stone-600',
};

/** Le filet de tranche, à gauche de la carte : la couleur de l'état. */
const TRANCHES = {
    brouillon: 'bg-laiton-300 dark:bg-laiton-700',
    en_cours: 'bg-emerald-600',
    en_pause: 'bg-amber-600',
    terminee: 'bg-stone-300 dark:bg-stone-700',
};
</script>

<template>
    <Head title="Mes parties" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="titre-ouvrage text-2xl">Mes parties</h1>
                <Link
                    :href="route('parties.create')"
                    class="rounded-md bg-stone-800 px-4 py-2 text-sm font-medium text-parchemin-50 shadow-sm transition hover:bg-stone-700 dark:bg-parchemin-100 dark:text-encre-900 dark:hover:bg-parchemin-50"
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
                    class="feuille grain-papier px-6 py-16 text-center"
                >
                    <h2 class="titre-ouvrage text-xl">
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
                        class="mt-6 inline-flex rounded-md bg-stone-800 px-4 py-2 text-sm font-medium text-parchemin-50 transition hover:bg-stone-700 dark:bg-parchemin-100 dark:text-encre-900 dark:hover:bg-parchemin-50"
                    >
                        Créer ma première partie
                    </Link>
                </div>

                <ul v-else class="space-y-3">
                    <li
                        v-for="partie in parties"
                        :key="partie.id"
                        class="group/carte relative"
                    >
                        <Link
                            :href="route('parties.show', partie.slug)"
                            class="feuille grain-papier group relative block overflow-hidden p-5 pl-6 transition hover:-translate-y-px hover:border-laiton-300 dark:hover:border-laiton-700"
                        >
                            <!-- La tranche du dossier : on reconnaît l'état
                                 d'une partie du coin de l'œil, avant d'avoir
                                 lu son nom. -->
                            <span
                                class="absolute inset-y-0 left-0 w-1 opacity-70 transition group-hover:opacity-100"
                                :class="
                                    TRANCHES[partie.statutCle] ??
                                    TRANCHES.brouillon
                                "
                                aria-hidden="true"
                            ></span>

                            <div
                                class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1"
                            >
                                <h2
                                    class="titre-ouvrage text-lg transition group-hover:text-stone-700 dark:group-hover:text-white"
                                >
                                    {{ partie.titre }}
                                </h2>
                                <span
                                    class="mention"
                                    :class="
                                        TONS[partie.statutCle] ?? TONS.brouillon
                                    "
                                >
                                    {{ partie.statut }}
                                </span>
                            </div>

                            <p
                                class="mt-2 text-sm text-stone-600 dark:text-stone-400"
                            >
                                {{ partie.regles }}
                                <span class="text-laiton-400">·</span>
                                {{ partie.joueurs }}
                                {{ partie.joueurs > 1 ? 'joueurs' : 'joueur' }}
                                <template v-if="partie.role === 'hote'">
                                    <span class="text-laiton-400">·</span>
                                    vous êtes l'hôte
                                </template>
                            </p>

                            <p
                                class="mt-1 text-xs italic text-stone-400 dark:text-stone-600"
                            >
                                {{
                                    partie.derniereSeance
                                        ? `Dernière séance ${partie.derniereSeance}`
                                        : 'Jamais jouée'
                                }}
                            </p>
                        </Link>

                        <button
                            v-if="partie.peutSupprimer"
                            type="button"
                            class="absolute bottom-4 right-4 rounded border border-parchemin-200 bg-parchemin-50/80 px-2.5 py-1 text-xs text-stone-500 opacity-0 transition hover:border-cire-400 hover:text-cire-600 focus-visible:opacity-100 group-hover/carte:opacity-100 dark:border-encre-700 dark:bg-encre-900/70 dark:text-stone-500 dark:hover:border-cire-500 dark:hover:text-cire-400 max-sm:opacity-100"
                            @click="supprimer(partie)"
                        >
                            Supprimer
                        </button>
                    </li>
                </ul>
            </div>
        </div>

        <ModaleDeConfirmation
            :ouverte="confirmation.ouverte.value"
            v-bind="confirmation.options.value"
            @repondre="confirmation.repondre"
        />
    </AuthenticatedLayout>
</template>

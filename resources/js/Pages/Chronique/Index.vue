<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PlumeEtEncrier from '@/Components/Gravures/PlumeEtEncrier.vue';
import { Head, Link } from '@inertiajs/vue3';

/**
 * La Chronique du monde, entière.
 *
 * La seule histoire qui traverse les parties (règles, §12) : ce que les
 * personnages d'avant ont laissé aux tables qui jouent après eux. Le
 * registre n'en montre que les dernières lignes ; ici, tout, page par
 * page, du plus récent au plus ancien.
 */
defineProps({
    entrees: Object,
    jeu: String,
    jeux: Array,
});

/** Peuple, rang, époque : ce qui est là, séparé proprement. */
const sousTitre = (entree) =>
    [entree.peuple, entree.rang, entree.epoque].filter(Boolean).join(' · ');

/** Le destin d'une entrée, dans la teinte de sa gravité. */
const DESTINS = {
    mort: 'text-cire-600 dark:text-cire-400',
    perdu: 'text-cire-600 dark:text-cire-400',
    vivant: 'text-lierre-600 dark:text-lierre-400',
    disparu: 'text-stone-500 dark:text-stone-400',
    exil: 'text-stone-500 dark:text-stone-400',
};
</script>

<template>
    <Head title="La Chronique du monde" />

    <AuthenticatedLayout largeur="max-w-3xl">
        <template #header>
            <div class="flex flex-wrap items-baseline justify-between gap-3">
                <h1 class="titre-ouvrage text-2xl">La Chronique du monde</h1>
                <p class="mention">Règles, section 12</p>
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
                <p
                    class="mx-auto max-w-xl text-center text-sm leading-relaxed text-stone-600 dark:text-stone-400"
                >
                    Ce que les personnages d'avant ont laissé au monde. Chaque
                    entrée a été confirmée par son joueur à la fin de son
                    histoire, et les parties qui commencent s'en souviennent.
                </p>

                <!-- Les onglets de jeu : la Chronique est cloisonnée par
                     système, une légende de la Terre du Milieu n'apparaît
                     pas aux tables de D&D. -->
                <div
                    v-if="jeux.length > 1"
                    class="mb-6 mt-6 flex justify-center gap-6 border-b border-parchemin-200 text-sm dark:border-encre-700"
                >
                    <Link
                        :href="route('chronique.index')"
                        class="relative pb-2 transition"
                        :class="
                            jeu === ''
                                ? 'border-b-2 border-laiton-500 text-stone-900 dark:text-stone-100'
                                : 'text-stone-500 hover:text-stone-700 dark:text-stone-400 dark:hover:text-stone-200'
                        "
                    >
                        Tous les mondes
                    </Link>
                    <Link
                        v-for="j in jeux"
                        :key="j.cle"
                        :href="route('chronique.index', { jeu: j.cle })"
                        class="relative pb-2 transition"
                        :class="
                            jeu === j.cle
                                ? 'border-b-2 border-laiton-500 text-stone-900 dark:text-stone-100'
                                : 'text-stone-500 hover:text-stone-700 dark:text-stone-400 dark:hover:text-stone-200'
                        "
                    >
                        {{ j.nom }}
                    </Link>
                </div>

                <!-- Un monde encore muet : la Chronique s'écrit en jouant. -->
                <div
                    v-if="entrees.data.length === 0"
                    class="feuille grain-papier mt-6 px-6 py-14 text-center"
                >
                    <PlumeEtEncrier
                        class="mx-auto h-24 w-auto text-laiton-500 dark:text-laiton-400"
                    />
                    <h2 class="titre-ouvrage mt-5 text-xl">
                        Le monde n'a encore retenu personne
                    </h2>
                    <p
                        class="mx-auto mt-3 max-w-sm text-sm leading-relaxed text-stone-600 dark:text-stone-400"
                    >
                        La Chronique s'écrit à la fin d'une histoire : quand un
                        personnage meurt ou qu'une partie s'achève, son joueur
                        décide de ce que le monde en gardera.
                    </p>
                </div>

                <ul v-else class="mt-2 space-y-4">
                    <li
                        v-for="entree in entrees.data"
                        :key="entree.id"
                        class="feuille grain-papier exlibris relative px-6 py-5 sm:px-8"
                    >
                        <div
                            class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1"
                        >
                            <h2 class="titre-ouvrage text-lg">
                                {{ entree.nom }}
                            </h2>
                            <span
                                class="mention"
                                :class="DESTINS[entree.destinCle] ?? ''"
                            >
                                {{ entree.destin }}
                            </span>
                        </div>

                        <p
                            v-if="sousTitre(entree)"
                            class="mt-0.5 text-xs text-stone-500 dark:text-stone-400"
                        >
                            {{ sousTitre(entree) }}
                        </p>

                        <p
                            class="texte-recit mt-3 !text-[0.95rem] leading-relaxed text-stone-700 dark:text-stone-300"
                        >
                            {{ entree.actes }}
                        </p>

                        <p
                            v-if="entree.traceAuMonde"
                            class="mt-2 border-l-2 border-laiton-400/60 pl-3 text-sm italic text-stone-600 dark:text-stone-400"
                        >
                            Ce que le monde en garde :
                            {{ entree.traceAuMonde }}
                        </p>

                        <p
                            v-if="entree.inscrite"
                            class="mt-3 text-right text-xs italic text-stone-400 dark:text-stone-600"
                        >
                            Inscrite le {{ entree.inscrite }}
                        </p>
                    </li>
                </ul>

                <!-- Page par page, sobrement : précédent et suivant. -->
                <div
                    v-if="entrees.prev_page_url || entrees.next_page_url"
                    class="mt-8 flex items-center justify-between text-sm"
                >
                    <Link
                        v-if="entrees.prev_page_url"
                        :href="entrees.prev_page_url"
                        class="rounded text-laiton-600 underline underline-offset-2 transition hover:text-laiton-500 dark:text-laiton-400"
                    >
                        ← Plus récentes
                    </Link>
                    <span v-else></span>
                    <Link
                        v-if="entrees.next_page_url"
                        :href="entrees.next_page_url"
                        class="rounded text-laiton-600 underline underline-offset-2 transition hover:text-laiton-500 dark:text-laiton-400"
                    >
                        Plus anciennes →
                    </Link>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

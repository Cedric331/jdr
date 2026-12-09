<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Checkbox from '@/Components/Checkbox.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

/**
 * La boutique : deux abonnements, des recharges, la bourse en tours.
 *
 * Tout s'affiche en TOURS, jamais en jetons d'API ni en dollars : un tour
 * de table en dépense un, c'est la seule phrase à retenir. Les prix, eux,
 * sont en euros TTC. Le renoncement au délai de rétractation se coche une
 * fois pour la page : sans lui, aucun bouton ne part.
 */
const props = defineProps({
    solde: { type: Object, required: true },
    paliers: { type: Array, default: () => [] },
    recharges: { type: Array, default: () => [] },
    // La clé du palier en cours, ou null.
    abonnement: { type: String, default: null },
    boutiquePrete: { type: Boolean, default: false },
    economieActive: { type: Boolean, default: false },
});

const renoncement = ref(false);
const enCours = ref(null);

const payer = (routeNom, parametre) => {
    enCours.value = `${routeNom}:${parametre}`;
    router.post(
        route(routeNom, parametre),
        { renoncement: renoncement.value },
        { onFinish: () => (enCours.value = null) },
    );
};
</script>

<template>
    <Head title="Boutique" />

    <AuthenticatedLayout largeur="max-w-4xl">
        <template #header>
            <div class="flex flex-wrap items-baseline justify-between gap-3">
                <h1 class="titre-ouvrage text-2xl">La boutique</h1>
                <p class="mention">
                    Votre bourse : {{ solde.tours }}
                    {{ solde.tours > 1 ? 'tours' : 'tour' }}
                    <template v-if="solde.recharge > 0">
                        ({{ solde.mois }} du mois, {{ solde.recharge }} de
                        recharge)
                    </template>
                </p>
            </div>
        </template>

        <div class="mx-auto max-w-4xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
            <p
                class="text-sm leading-relaxed text-stone-600 dark:text-stone-400"
            >
                Chaque tour de table dépense un tour de votre bourse ; la
                création d'un personnage, l'ouverture d'une partie et son
                épilogue aussi. Les résumés et la mémoire du maître du jeu sont
                offerts. Une séance de trois heures fait environ quarante-cinq
                tours.
            </p>

            <p
                v-if="!boutiquePrete"
                class="feuille border-l-[3px] border-l-cire-500 px-4 py-3 text-sm text-stone-600 dark:text-stone-400"
            >
                La boutique ouvre bientôt : les paiements ne sont pas encore
                branchés. Votre bourse, elle, fonctionne déjà.
            </p>

            <!-- Les deux abonnements. -->
            <section>
                <h2 class="titre-ouvrage text-lg">Les abonnements</h2>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <article
                        v-for="palier in paliers"
                        :key="palier.cle"
                        class="feuille grain-papier flex flex-col p-5"
                        :class="{
                            'border-laiton-400 dark:border-laiton-600':
                                abonnement === palier.cle,
                        }"
                    >
                        <h3 class="font-serif text-lg">{{ palier.nom }}</h3>
                        <p class="mt-1">
                            <span
                                class="font-mono text-2xl tabular-nums text-stone-900 dark:text-stone-100"
                                >{{ palier.prix }} €</span
                            >
                            <span class="mention"> / mois</span>
                        </p>
                        <p
                            class="mt-2 text-sm text-stone-600 dark:text-stone-400"
                        >
                            {{ palier.tours }} tours chaque mois, soit environ
                            {{ Math.floor(palier.tours / 45) }} séances de trois
                            heures. L'enveloppe se renouvelle à la date
                            anniversaire et ne se reporte pas.
                        </p>
                        <div class="mt-auto pt-4">
                            <p
                                v-if="abonnement === palier.cle"
                                class="mention text-lierre-700 dark:text-lierre-400"
                            >
                                Votre abonnement en cours
                            </p>
                            <button
                                v-else
                                type="button"
                                class="inline-flex items-center justify-center rounded-md border border-laiton-600 bg-gradient-to-b from-laiton-500 to-laiton-600 px-4 py-2 text-sm font-semibold text-parchemin-50 shadow-sm transition hover:from-laiton-400 hover:to-laiton-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-40 dark:border-laiton-500 dark:from-laiton-400 dark:to-laiton-500 dark:text-encre-950"
                                :disabled="
                                    !boutiquePrete ||
                                    !palier.disponible ||
                                    enCours !== null
                                "
                                @click="payer('boutique.abonner', palier.cle)"
                            >
                                S'abonner
                            </button>
                        </div>
                    </article>
                </div>
            </section>

            <!-- Les recharges : pour finir le mois sans attendre. -->
            <section>
                <h2 class="titre-ouvrage text-lg">Les recharges</h2>
                <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                    Des tours payés en plus : ils restent d'un mois sur l'autre,
                    et se dépensent après l'enveloppe du mois.
                </p>
                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <button
                        v-for="recharge in recharges"
                        :key="recharge.index"
                        type="button"
                        class="feuille grain-papier p-4 text-left transition hover:border-laiton-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-40 dark:hover:border-laiton-600"
                        :disabled="
                            !boutiquePrete ||
                            !recharge.disponible ||
                            enCours !== null
                        "
                        @click="payer('boutique.recharger', recharge.index)"
                    >
                        <span
                            class="block font-mono text-xl tabular-nums text-stone-900 dark:text-stone-100"
                            >{{ recharge.prix }} €</span
                        >
                        <span class="mention">{{ recharge.tours }} tours</span>
                    </button>
                </div>
            </section>

            <!-- Le consentement, une fois pour la page : sans lui, le
                 serveur refuse les trois boutons. -->
            <label class="flex items-start gap-3">
                <Checkbox
                    v-model:checked="renoncement"
                    name="renoncement"
                    class="mt-0.5"
                />
                <span class="text-sm text-stone-600 dark:text-stone-400">
                    Je demande l'exécution immédiate du service et je renonce à
                    mon délai de rétractation de quatorze jours, comme le
                    prévoient les
                    <Link
                        :href="route('conditions-de-vente')"
                        class="underline underline-offset-2"
                        >conditions de vente</Link
                    >.
                </span>
            </label>

            <!-- Le portail Stripe : factures, carte, résiliation. -->
            <p class="text-sm text-stone-500 dark:text-stone-400">
                <template v-if="abonnement">
                    Pour changer de palier, retrouver vos factures ou résilier
                    (en trois clics, sans justification) :
                    <a
                        :href="route('boutique.portail')"
                        class="underline underline-offset-2"
                        >gérer mon abonnement</a
                    >.
                </template>
                <template v-else>
                    Paiement par carte, sécurisé par Stripe. Nous ne voyons ni
                    ne conservons jamais votre numéro de carte.
                </template>
            </p>
        </div>
    </AuthenticatedLayout>
</template>
